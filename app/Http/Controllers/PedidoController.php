<?php

namespace App\Http\Controllers;

use App\Actions\Pedidos\CambiarEstadoPedido;
use App\Models\Pedido;
use App\Models\PerfilPrestador;
use App\Models\Servicio;
use App\Models\User;
use App\Notifications\EstadoPedidoActualizado;
use App\Support\Auditoria;
use App\Support\Idempotencia;
use App\Support\Moderacion\FiltroContenido;
use App\Support\Moderacion\ModeracionPedidos;
use App\Support\Pedidos\TransicionesPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PedidoController extends Controller
{
    /** Tope de pedidos que viajan al navegador (la vista filtra y ordena en el cliente). */
    private const MAX_PEDIDOS = 100;

    /** Disputa del pedido (RF-38): solo lo que ven las dos partes; nada del mediador. */
    private const DISPUTA = 'disputa:id,pedido_id,estado,motivo,resolucion_notas';

    /**
     * Pestaña "Pedidos": los pedidos del usuario según su rol.
     *  - Prestador: los que recibió (sin los retenidos por moderación).
     *  - Cliente: los que solicitó.
     * Cada pedido trae `acciones`: a qué estados puede moverlo ESTE usuario ahora mismo, así la
     * pantalla muestra exactamente los botones que la máquina de estados permite.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $perfil      = PerfilPrestador::where('user_id', $user->id)->first();
        $esPrestador = $user->hasRole('prestador') && $perfil !== null;

        if ($esPrestador) {
            $pedidos = Pedido::whereHas('servicio', fn ($q) => $q->where('perfil_prestador_id', $perfil->id))
                ->visibleParaPrestador()
                ->with([
                    'cliente:id,nombre,foto_path', // nunca correo, teléfono ni códigos
                    'servicio.categoria:id,nombre',
                    'servicio.perfilPrestador:id,user_id',
                    self::DISPUTA,
                ])
                ->latest()
                ->limit(self::MAX_PEDIDOS)
                ->get();
        } else {
            $pedidos = Pedido::where('cliente_id', $user->id)
                ->with([
                    'servicio.categoria:id,nombre',
                    'servicio.perfilPrestador:id,user_id',
                    'servicio.perfilPrestador.user:id,nombre,foto_path',
                    'resena',
                    self::DISPUTA,
                ])
                ->latest()
                ->limit(self::MAX_PEDIDOS)
                ->get();
        }

        $pedidos->each(fn (Pedido $p) => $p->setAttribute('acciones', $this->accionesPara($user, $p)));

        return Inertia::render('Pedidos/Index', [
            'esPrestador' => $esPrestador,
            'pedidos'     => $pedidos,
        ]);
    }

    /**
     * Estados a los que ESTE usuario puede mover el pedido. Entrar o salir de "en_disputa" no es una
     * acción manual (se hace desde el flujo de disputas), así que no se ofrece como botón.
     *
     * @return list<string>
     */
    private function accionesPara(User $user, Pedido $pedido): array
    {
        $actores = CambiarEstadoPedido::actoresDe($user, $pedido);

        return array_values(array_filter(
            TransicionesPedido::permitidas($pedido->estado, $actores),
            fn (string $destino) => ! CambiarEstadoPedido::involucraDisputa($pedido->estado, $destino),
        ));
    }

    /**
     * El cliente solicita un servicio.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'servicio_id'        => 'required|integer|exists:servicios,id',
            'direccion_servicio' => 'required|string|max:255',
            'fecha_deseada'      => 'nullable|date|after_or_equal:today',
            'comentarios'        => 'nullable|string|max:1000',
        ]);

        // Idempotencia: la cola offline del cliente puede reintentar; con la misma
        // cabecera Idempotency-Key el pedido se crea (y se notifica) una sola vez.
        $resultado = Idempotencia::ejecutar($request, 'pedidos.store', function () use ($validated) {
            $servicio = Servicio::with('perfilPrestador.user')->findOrFail($validated['servicio_id']);
            $perfil   = $servicio->perfilPrestador;

            // El servicio debe estar publicado y su prestador verificado y sin baneo (RF-08):
            // el catálogo ya filtra esto, pero el endpoint no debe fiarse del frontend.
            if (! $servicio->activo || $perfil === null || ! $perfil->estaVerificado() || $perfil->user?->estaBaneado()) {
                throw ValidationException::withMessages([
                    'servicio_id' => 'Este servicio no está disponible para contratación.',
                ]);
            }

            // Nadie puede contratar su propio servicio.
            if ($perfil->user_id === Auth::id()) {
                throw ValidationException::withMessages([
                    'servicio_id' => 'No puedes contratar tu propio servicio.',
                ]);
            }

            // Filtro de seguridad: lo claramente ilegal se rechaza y queda registrado; lo dudoso se
            // crea pero queda retenido hasta que un administrador lo revise (el prestador no lo ve).
            $revision = ModeracionPedidos::evaluar($validated['direccion_servicio'], $validated['comentarios'] ?? null);

            if ($revision['nivel'] === FiltroContenido::BLOQUEO) {
                ModeracionPedidos::registrarBloqueo(Auth::user(), $servicio, $revision['categorias']);

                throw ValidationException::withMessages([
                    'comentarios' => ModeracionPedidos::MENSAJE_BLOQUEO,
                ]);
            }

            $retenido = $revision['nivel'] === FiltroContenido::REVISION;

            // Insertar ÚNICAMENTE en las columnas que sí existen en la base de datos:
            // cliente_id, servicio_id, estado, direccion_servicio, comentarios, fecha_programada
            $pedido = DB::transaction(function () use ($validated, $servicio, $revision, $retenido) {
                $pedido = Pedido::create([
                    'cliente_id'         => Auth::id(),
                    'servicio_id'        => $servicio->id,
                    'estado'             => Pedido::PENDIENTE,
                    'direccion_servicio' => $validated['direccion_servicio'],
                    'comentarios'        => $validated['comentarios'] ?? null,
                    'fecha_programada'   => $validated['fecha_deseada'] ?? now()->addDays(1),
                ]);

                Auditoria::registrar('pedido.creado', 'pedido', $pedido->id, null, [
                    'estado'      => Pedido::PENDIENTE,
                    'servicio_id' => $servicio->id,
                ]);

                if ($retenido) {
                    $pedido->forceFill([
                        'moderacion_estado'  => Pedido::MOD_EN_REVISION,
                        'moderacion_motivos' => $revision['categorias'],
                    ])->save();

                    Auditoria::registrar(ModeracionPedidos::ACCION_RETENIDO, 'pedido', $pedido->id, null, [
                        'categorias' => $revision['categorias'],
                    ]);
                }

                return $pedido;
            });

            // Notificar al prestador a través de las relaciones. Un pedido retenido no lo avisa:
            // se le notifica cuando un administrador lo apruebe.
            $prestadorUser = optional($servicio->perfilPrestador)->user;
            if ($prestadorUser && ! $retenido) {
                $prestadorUser->notify(new EstadoPedidoActualizado($pedido, Pedido::PENDIENTE));
            }

            return ['pedido_id' => $pedido->id, 'retenido' => $retenido];
        });

        $duplicado = $resultado['duplicado'] ?? false;
        $retenido  = (bool) ($resultado['retenido'] ?? false);

        // Reenvío desde la cola offline (axios con Accept: application/json).
        if ($request->wantsJson()) {
            return response()->json(
                ['pedido_id' => $resultado['pedido_id'], 'duplicado' => $duplicado, 'en_revision' => $retenido],
                $duplicado ? 200 : 201
            );
        }

        return redirect()->back()->with(
            'success',
            $retenido
                ? 'Tu solicitud quedó en revisión de seguridad. El prestador la verá en cuanto se apruebe.'
                : '¡Pedido solicitado exitosamente!'
        );
    }

    /**
     * Cambia el estado de un pedido. Las reglas viven en TransicionesPedido y
     * CambiarEstadoPedido (RF-24); aquí solo se valida la petición y se responde.
     */
    public function updateEstado(Request $request, Pedido $pedido, CambiarEstadoPedido $accion): RedirectResponse
    {
        $user = Auth::user();

        $request->validate([
            'estado' => ['required', 'string', Rule::in(Pedido::ESTADOS)],
        ]);

        $pedido->loadMissing(['servicio.perfilPrestador.user', 'cliente']);

        $actores = CambiarEstadoPedido::actoresDe($user, $pedido);

        if ($actores === []) {
            abort(403, 'No tienes permiso para gestionar este pedido.');
        }

        $error = $accion->ejecutar($pedido, $request->estado, $actores, $user);

        if ($error !== null) {
            return redirect()->back()->with('error', $error);
        }

        return redirect()->back()->with('success', "El pedido #{$pedido->id} ahora está '{$request->estado}'.");
    }
}
