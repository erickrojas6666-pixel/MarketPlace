<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\PerfilPrestador;
use App\Models\Servicio;
use App\Support\Pedidos\ResumenPedidos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Inicio: el prestador administra sus servicios; el cliente explora y contrata desde aquí mismo.
 * Los pedidos viven en su propia pestaña (PedidoController::index); aquí solo va un resumen.
 */
class DashboardController extends Controller
{
    /** Límites para no enviar listas sin tope al navegador (el catálogo completo está en "Explorar"). */
    private const MAX_CATALOGO = 100;
    private const MAX_NOTIFICACIONES = 20;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        // Valores por defecto: si algo falla, el dashboard igual se renderiza vacío.
        $datos = [
            'esPrestador'       => false,
            'perfil'            => null,
            'servicios'         => [],
            'categorias'        => [],
            'todosLosServicios' => [],
            'notificaciones'    => [],
            'resumenPedidos'    => [
                'porAtender'  => 0, // esperan una acción de esta persona
                'activos'     => 0, // en marcha (cliente) / en curso (prestador)
                'completados' => 0,
            ],
        ];

        try {
            // El perfil se consulta sin crearlo. Que exista un perfil NO convierte
            // a nadie en prestador: lo define el rol.
            $perfil = PerfilPrestador::where('user_id', $user->id)->first();
            $esPrestador = $user->hasRole('prestador') && $perfil !== null;

            $datos['esPrestador'] = $esPrestador;
            $datos['perfil'] = $perfil;

            if ($esPrestador) {
                $datos['servicios'] = Servicio::where('perfil_prestador_id', $perfil->id)
                    ->latest()
                    ->get();

                $porEstado = ResumenPedidos::consultaDelPrestador((int) $perfil->id)
                    ->selectRaw('estado, count(*) as total')
                    ->groupBy('estado')
                    ->pluck('total', 'estado');

                $datos['resumenPedidos'] = [
                    'porAtender'  => (int) collect(ResumenPedidos::estadosPorAtenderPrestador())->sum(fn ($e) => $porEstado[$e] ?? 0),
                    'activos'     => (int) ($porEstado[Pedido::EN_PROGRESO] ?? 0),
                    'completados' => (int) collect([Pedido::COMPLETADO, Pedido::CONFIRMADO])->sum(fn ($e) => $porEstado[$e] ?? 0),
                ];
            } else {
                $porEstado = Pedido::where('cliente_id', $user->id)
                    ->selectRaw('estado, count(*) as total')
                    ->groupBy('estado')
                    ->pluck('total', 'estado');

                $datos['resumenPedidos'] = [
                    'porAtender'  => (int) collect(ResumenPedidos::estadosPorAtenderCliente())->sum(fn ($e) => $porEstado[$e] ?? 0),
                    'activos'     => (int) collect([Pedido::PENDIENTE, Pedido::ACEPTADO, Pedido::PAGADO, Pedido::EN_PROGRESO, Pedido::EN_DISPUTA])
                        ->sum(fn ($e) => $porEstado[$e] ?? 0),
                    'completados' => (int) collect([Pedido::COMPLETADO, Pedido::CONFIRMADO])->sum(fn ($e) => $porEstado[$e] ?? 0),
                ];
            }

            // Catálogo para contratar desde el inicio: solo servicios activos de prestadores
            // verificados y sin baneo (RF-08), sin los del propio usuario.
            $datos['todosLosServicios'] = Servicio::with([
                'categoria:id,nombre',
                'perfilPrestador:id,user_id',
                'perfilPrestador.user:id,nombre,foto_path',
            ])
                ->activos()
                ->deCuentaActiva()
                ->whereHas(
                    'perfilPrestador',
                    fn ($q) => $q->where('estado_verificacion', PerfilPrestador::ESTADO_VERIFICADO)
                        ->where('user_id', '!=', $user->id)
                )
                ->latest()
                ->limit(self::MAX_CATALOGO)
                ->get();

            $datos['categorias'] = Categoria::orderBy('nombre')->get();

            $datos['notificaciones'] = $user->unreadNotifications()
                ->latest()
                ->limit(self::MAX_NOTIFICACIONES)
                ->get();
        } catch (Throwable $e) {
            // Sin datos personales en el log: solo el ID y el motivo técnico.
            Log::error('Dashboard: no se pudieron cargar los datos.', [
                'user_id' => $user->id,
                'clase'   => $e::class,
                'error'   => $e->getMessage(),
            ]);

            $session = $request->session();
            $session->now('error', 'No pudimos cargar toda tu información. Intenta recargar la página.');
        }

        return Inertia::render('Dashboard', $datos);
    }
}
