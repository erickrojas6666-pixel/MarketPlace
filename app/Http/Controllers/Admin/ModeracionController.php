<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Usuarios\GestionBaneo;
use App\Http\Controllers\Controller;
use App\Models\LogAuditorium;
use App\Models\Pedido;
use App\Models\Servicio;
use App\Models\User;
use App\Notifications\EstadoPedidoActualizado;
use App\Support\Auditoria;
use App\Support\Moderacion\ModeracionPedidos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de moderación: pedidos que el filtro retuvo (aprobar / rechazar, con opción de banear al
 * cliente) e intentos que el filtro bloqueó, para decidir si una cuenta debe ser baneada.
 */
class ModeracionController extends Controller
{
    private const VISTAS = ['pendientes', 'historial', 'bloqueados'];
    private const LIMITE = 50;

    public function index(Request $request): Response
    {
        $vista = $request->query('vista');
        $vista = in_array($vista, self::VISTAS, true) ? $vista : 'pendientes';

        return Inertia::render('Admin/Moderacion/Index', [
            'vista'     => $vista,
            'conteos'   => [
                'pendientes' => self::pendientes()->count(),
                'historial'  => Pedido::whereIn('moderacion_estado', [Pedido::MOD_APROBADO, Pedido::MOD_RECHAZADO])->count(),
                'bloqueados' => LogAuditorium::where('accion', ModeracionPedidos::ACCION_BLOQUEADO)
                    ->where('creada_en', '>=', now()->subDays(30))
                    ->count(),
            ],
            'etiquetas' => ModeracionPedidos::etiquetas(),
            'pedidos'   => $vista === 'bloqueados' ? [] : $this->pedidos($vista),
            'intentos'  => $vista === 'bloqueados' ? $this->intentos() : [],
            'minMotivo' => GestionBaneo::MIN_MOTIVO,
        ]);
    }

    /** Aprueba un pedido retenido: desde ese momento el prestador lo ve y se le avisa. */
    public function aprobar(Request $request, Pedido $pedido): RedirectResponse
    {
        $pedido->loadMissing(['cliente', 'servicio.perfilPrestador.user']);

        $prestador = $pedido->servicio?->perfilPrestador?->user;

        if ($pedido->cliente?->estaBaneado()) {
            return redirect()->back()->with('error', 'La cuenta del cliente está baneada: rechaza el pedido en lugar de aprobarlo.');
        }

        if ($prestador === null || $prestador->estaBaneado()) {
            return redirect()->back()->with('error', 'El prestador ya no está disponible: rechaza el pedido.');
        }

        $moderadorId = $request->user()->id;

        $aprobado = DB::transaction(function () use ($pedido, $moderadorId) {
            if (! $this->sigueRetenido($pedido)) {
                return false;
            }

            $pedido->forceFill([
                'moderacion_estado' => Pedido::MOD_APROBADO,
                'moderado_por'      => $moderadorId,
                'moderado_en'       => now(),
            ])->save();

            Auditoria::registrar(
                'pedido.moderacion_aprobada',
                'pedido',
                $pedido->id,
                ['moderacion_estado' => Pedido::MOD_EN_REVISION],
                ['moderacion_estado' => Pedido::MOD_APROBADO],
            );

            return true;
        });

        if (! $aprobado) {
            return redirect()->back()->with('error', 'Este pedido ya no está en revisión (otra persona lo revisó o el cliente lo canceló).');
        }

        // Fuera de la transacción: ahora sí se le avisa al prestador de la nueva solicitud.
        $prestador->notify(new EstadoPedidoActualizado($pedido, Pedido::PENDIENTE));

        return redirect()->back()->with('success', "Pedido #{$pedido->id} aprobado: el prestador ya puede verlo.");
    }

    /**
     * Rechaza un pedido retenido: queda cancelado y el prestador nunca lo llega a ver.
     * Opcionalmente banea al cliente en el mismo paso (las mismas reglas que el panel de usuarios).
     */
    public function rechazar(Request $request, Pedido $pedido, GestionBaneo $baneo): RedirectResponse
    {
        $datos = $request->validate([
            'nota'         => ['nullable', 'string', 'max:500'],
            'banear'       => ['sometimes', 'boolean'],
            'motivo_baneo' => ['nullable', 'string', 'max:500'],
        ]);

        $moderador = $request->user();
        $nota      = filled($datos['nota'] ?? null) ? trim($datos['nota']) : null;

        $pedido->loadMissing('cliente');

        $rechazado = DB::transaction(function () use ($pedido, $moderador, $nota) {
            if (! $this->sigueRetenido($pedido)) {
                return false;
            }

            $pedido->forceFill([
                'estado'            => Pedido::CANCELADO,
                'moderacion_estado' => Pedido::MOD_RECHAZADO,
                'moderado_por'      => $moderador->id,
                'moderado_en'       => now(),
            ])->save();

            Auditoria::registrar(
                'pedido.moderacion_rechazada',
                'pedido',
                $pedido->id,
                ['estado' => Pedido::PENDIENTE, 'moderacion_estado' => Pedido::MOD_EN_REVISION],
                ['estado' => Pedido::CANCELADO, 'moderacion_estado' => Pedido::MOD_RECHAZADO, 'nota' => $nota],
            );

            return true;
        });

        if (! $rechazado) {
            return redirect()->back()->with('error', 'Este pedido ya no está en revisión (otra persona lo revisó o el cliente lo canceló).');
        }

        $pedido->cliente?->notify(new EstadoPedidoActualizado(
            $pedido,
            Pedido::CANCELADO,
            'No cumple las normas de la plataforma.'
        ));

        $mensaje = "Pedido #{$pedido->id} rechazado y cancelado.";

        if ($request->boolean('banear') && $pedido->cliente !== null) {
            $error = $baneo->banear($moderador, $pedido->cliente, (string) ($datos['motivo_baneo'] ?? ''));

            if ($error !== null) {
                return redirect()->back()->with('error', "{$mensaje} No se pudo banear al cliente: {$error}");
            }

            $mensaje .= ' La cuenta del cliente quedó baneada.';
        }

        return redirect()->back()->with('success', $mensaje);
    }

    /** Pedidos que siguen esperando decisión (si el cliente ya lo canceló, no hay nada que decidir). */
    private static function pendientes()
    {
        return Pedido::where('moderacion_estado', Pedido::MOD_EN_REVISION)
            ->where('estado', Pedido::PENDIENTE);
    }

    /** Revisa con el registro bloqueado que nadie más lo resolvió mientras se decidía. */
    private function sigueRetenido(Pedido $pedido): bool
    {
        $actual = Pedido::whereKey($pedido->id)->lockForUpdate()->first(['id', 'estado', 'moderacion_estado']);

        return $actual !== null
            && $actual->moderacion_estado === Pedido::MOD_EN_REVISION
            && $actual->estado === Pedido::PENDIENTE;
    }

    /** @return list<array<string, mixed>> */
    private function pedidos(string $vista): array
    {
        $consulta = $vista === 'historial'
            ? Pedido::whereIn('moderacion_estado', [Pedido::MOD_APROBADO, Pedido::MOD_RECHAZADO])->latest('moderado_en')
            : self::pendientes()->oldest();

        $pedidos = $consulta
            ->with([
                'cliente:id,nombre,email,baneado_en',
                'servicio:id,titulo,perfil_prestador_id',
                'servicio.perfilPrestador:id,user_id',
                'servicio.perfilPrestador.user:id,nombre',
            ])
            ->limit(self::LIMITE)
            ->get();

        $moderadores = User::whereIn('id', $pedidos->pluck('moderado_por')->filter()->unique())
            ->pluck('nombre', 'id');

        return $pedidos->map(fn (Pedido $p) => [
            'id'                 => $p->id,
            'creado'             => $p->created_at?->toIso8601String(),
            'direccion_servicio' => $p->direccion_servicio,
            'comentarios'        => $p->comentarios,
            'categorias'         => $p->moderacion_motivos ?? [],
            'moderacion_estado'  => $p->moderacion_estado,
            'moderado_en'        => $p->moderado_en?->toIso8601String(),
            'moderador'          => $moderadores[$p->moderado_por] ?? null,
            'servicio'           => $p->servicio?->titulo,
            'prestador'          => $p->servicio?->perfilPrestador?->user?->nombre,
            'cliente'            => $p->cliente ? [
                'id'      => $p->cliente->id,
                'nombre'  => $p->cliente->nombre,
                'email'   => $p->cliente->email,
                'baneado' => $p->cliente->estaBaneado(),
            ] : null,
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function intentos(): array
    {
        $registros = LogAuditorium::where('accion', ModeracionPedidos::ACCION_BLOQUEADO)
            ->latest('creada_en')
            ->limit(self::LIMITE)
            ->get();

        $idsUsuarios = $registros->pluck('entidad_id')->unique()->values();

        $usuarios = User::whereIn('id', $idsUsuarios)->get(['id', 'nombre', 'email', 'baneado_en'])->keyBy('id');

        $servicios = Servicio::whereIn(
            'id',
            $registros->map(fn ($r) => data_get($r->datos_despues, 'servicio_id'))->filter()->unique()->values()
        )->pluck('titulo', 'id');

        // Cuántas veces lo intentó en total: quien insiste es el candidato a baneo.
        $totales = LogAuditorium::where('accion', ModeracionPedidos::ACCION_BLOQUEADO)
            ->whereIn('entidad_id', $idsUsuarios)
            ->selectRaw('entidad_id, count(*) as total')
            ->groupBy('entidad_id')
            ->pluck('total', 'entidad_id');

        return $registros->map(function (LogAuditorium $r) use ($usuarios, $servicios, $totales) {
            $usuario = $usuarios->get($r->entidad_id);

            return [
                'id'         => $r->id,
                'fecha'      => $r->creada_en?->toIso8601String(),
                'categorias' => data_get($r->datos_despues, 'categorias', []),
                'servicio'   => $servicios[data_get($r->datos_despues, 'servicio_id')] ?? null,
                'intentos'   => (int) ($totales[$r->entidad_id] ?? 1),
                'usuario'    => $usuario ? [
                    'id'      => $usuario->id,
                    'nombre'  => $usuario->nombre,
                    'email'   => $usuario->email,
                    'baneado' => $usuario->estaBaneado(),
                ] : null,
            ];
        })->all();
    }
}
