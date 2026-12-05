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
 * Inicio: el prestador administra sus servicios; el cliente ve un panel con lo que necesita su
 * atención, sus pedidos en curso y los servicios que ya contrató. Los pedidos completos viven en
 * su propia pestaña (PedidoController::index); aquí solo va un resumen.
 */
class DashboardController extends Controller
{
    /** Límites para no enviar listas sin tope al navegador (el catálogo completo está en "Explorar"). */
    private const MAX_CATALOGO = 100;
    private const MAX_NOTIFICACIONES = 20;

    /** Tarjetas de pedidos que muestra el Inicio del cliente (el detalle completo está en "Pedidos"). */
    private const MAX_PEDIDOS_INICIO = 4;

    /** Servicios ya contratados que se ofrecen para "Pedir de nuevo". */
    private const MAX_CONTRATADOS = 6;

    /** Relaciones de cada pedido del cliente (las mismas que usa la pestaña "Pedidos"). */
    private const RELACIONES_PEDIDO = [
        'servicio.categoria:id,nombre',
        'servicio.perfilPrestador:id,user_id',
        'servicio.perfilPrestador.user:id,nombre,foto_path',
    ];

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        // Valores por defecto: si algo falla, el dashboard igual se renderiza vacío.
        $datos = [
            'esPrestador'          => false,
            'perfil'               => null,
            'servicios'            => [],
            'categorias'           => [],
            'todosLosServicios'    => [],
            'notificaciones'       => [],
            'pedidosPorAtender'    => [], // cliente: le toca pagar o confirmar
            'pedidosEnCurso'       => [], // cliente: en marcha, esperando a otros
            'serviciosContratados' => [], // cliente: IDs de servicios ya terminados (para "Pedir de nuevo")
            'resumenPedidos'       => [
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

                // Panel del cliente: lo que le toca a él, lo que está en marcha y lo que ya contrató.
                $datos['pedidosPorAtender'] = Pedido::where('cliente_id', $user->id)
                    ->whereIn('estado', ResumenPedidos::estadosPorAtenderCliente())
                    ->with(self::RELACIONES_PEDIDO)
                    ->latest()
                    ->limit(self::MAX_PEDIDOS_INICIO)
                    ->get();

                $datos['pedidosEnCurso'] = Pedido::where('cliente_id', $user->id)
                    ->whereIn('estado', [Pedido::PENDIENTE, Pedido::PAGADO, Pedido::EN_PROGRESO, Pedido::EN_DISPUTA])
                    ->with(self::RELACIONES_PEDIDO)
                    ->latest()
                    ->limit(self::MAX_PEDIDOS_INICIO)
                    ->get();

                $datos['serviciosContratados'] = Pedido::where('cliente_id', $user->id)
                    ->whereIn('estado', [Pedido::COMPLETADO, Pedido::CONFIRMADO])
                    ->latest()
                    ->limit(50)
                    ->pluck('servicio_id')
                    ->unique()
                    ->take(self::MAX_CONTRATADOS)
                    ->values();
            }

            // Catálogo: solo servicios activos de prestadores verificados y sin baneo (RF-08),
            // sin los del propio usuario. En el Inicio ya no se muestra completo; se usa para
            // "Pedir de nuevo" y para la copia sin conexión.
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