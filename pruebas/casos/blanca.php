<?php
/**
 * CAJA BLANCA: casos diseñados leyendo el código para cubrir sentencias, ramas y caminos.
 * Cada caso ejecuta el archivo real de app/ indicado en su grupo.
 */

use App\Actions\Pagos\LiberarPago;
use App\Actions\Pedidos\CambiarEstadoPedido as CE;
use App\Models\Pedido as P;
use App\Policies\PedidoPolicy;
use App\Services\MercadoPagoService;
use App\Support\Chat\AccesoChat;
use App\Support\Idempotencia;
use App\Support\Moderacion\FiltroContenido as FC;
use App\Support\Moderacion\ModeracionPedidos as MP;
use App\Support\Pedidos\TransicionesPedido as TR;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

const CATS = [
    'drogas'     => ['etiqueta' => 'Drogas',     'bloqueo' => ['cocaína', 'marihuana', 'droga'], 'revision' => ['narcótico', 'polvo blanco']],
    'armas'      => ['etiqueta' => 'Armas',      'bloqueo' => ['arma', 'pistola', 'fusil'],      'revision' => ['munición', 'cuchillo']],
    'explosivos' => ['etiqueta' => 'Explosivos', 'bloqueo' => ['bomba', 'explosivo'],            'revision' => ['petardo']],
];

function banderas(bool $cot, bool $esc, bool $dis): void
{
    config([
        'marketplace.cotizaciones_habilitadas' => $cot,
        'marketplace.escrow_habilitado'        => $esc,
        'marketplace.disputas_habilitadas'     => $dis,
    ]);
}

// =======================================================================================
// 1. TransicionesPedido — cobertura de las 3 decisiones de mapa() (2^3 = 8 combinaciones)
// =======================================================================================
T::grupo('Caja blanca', 'TransicionesPedido::mapa/permitidas/permite');

/** Oráculo escrito a mano a partir del flujo RF-24 descrito en el código. */
function oraculo_mapa(bool $cot, bool $esc, bool $dis): array
{
    $m = [
        'pendiente'   => ['rechazado' => ['prestador'], 'cancelado' => ['cliente']],
        'cotizado'    => ['aceptado' => ['cliente'], 'rechazado' => ['cliente'], 'cancelado' => ['cliente', 'prestador']],
        'aceptado'    => ['cancelado' => ['prestador']],
        'pagado'      => ['en_progreso' => ['prestador'], 'cancelado' => ['mediador']],
        'en_progreso' => ['completado' => ['prestador'], 'cancelado' => ['prestador']],
        'completado'  => ['confirmado' => ['cliente', 'sistema']],
        'en_disputa'  => ['confirmado' => ['mediador'], 'cancelado' => ['mediador']],
    ];
    if ($cot) { $m['pendiente']['cotizado'] = ['prestador']; } else { $m['pendiente']['aceptado'] = ['prestador']; }
    if ($esc) { $m['aceptado']['pagado'] = ['sistema']; } else { $m['aceptado']['en_progreso'] = ['prestador']; }
    if ($dis) { $m['completado']['en_disputa'] = ['cliente']; }
    return $m;
}

function normaliza_mapa(array $m): array
{
    foreach ($m as &$destinos) {
        foreach ($destinos as &$actores) { sort($actores); }
        ksort($destinos);
    }
    ksort($m);
    return $m;
}

$combos = [];
foreach ([false, true] as $c) foreach ([false, true] as $e) foreach ([false, true] as $d) { $combos[] = [$c, $e, $d]; }

foreach ($combos as $i => [$c, $e, $d]) {
    $etq = sprintf('cot=%d esc=%d dis=%d', $c, $e, $d);
    T::caso(sprintf('BB-TR-%02d', $i + 1), "mapa() con banderas $etq coincide con el flujo RF-24", function () use ($c, $e, $d) {
        banderas($c, $e, $d);
        igual(normaliza_mapa(oraculo_mapa($c, $e, $d)), normaliza_mapa(TR::mapa()));
    });
}

T::caso('BB-TR-09', 'Invariantes en las 8 combinaciones: finales sin salida, destinos válidos, sin auto-transición, actores conocidos', function () use ($combos) {
    $actoresValidos = [TR::CLIENTE, TR::PRESTADOR, TR::MEDIADOR, TR::SISTEMA];
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        $mapa = TR::mapa();
        foreach (P::FINALES as $final) {
            ok(! isset($mapa[$final]), "estado final '$final' tiene salidas (cot=$c esc=$e dis=$d)");
        }
        foreach ($mapa as $origen => $destinos) {
            ok(in_array($origen, P::ESTADOS, true), "origen inválido $origen");
            foreach ($destinos as $destino => $actores) {
                ok(in_array($destino, P::ESTADOS, true), "destino inválido $destino");
                ok($origen !== $destino, "auto-transición en $origen");
                ok($actores !== [], "transición {$origen}→$destino sin actores");
                foreach ($actores as $a) { ok(in_array($a, $actoresValidos, true), "actor desconocido $a"); }
            }
        }
    }
});

T::caso('BB-TR-10', 'permitidas(): estado desconocido y lista de actores vacía devuelven []', function () {
    igual([], TR::permitidas('inexistente', [TR::CLIENTE]));
    igual([], TR::permitidas(P::PENDIENTE, []));
    igual([], TR::permitidas(P::PENDIENTE, ['intruso']));
});

T::caso('BB-TR-11', 'permitidas(): actor con varios roles obtiene la unión de destinos', function () {
    $sol = TR::permitidas(P::PENDIENTE, [TR::CLIENTE, TR::PRESTADOR]);
    iguales_conjunto(['rechazado', 'cancelado', 'aceptado'], $sol);
});

T::caso('BB-TR-12', 'permite(): comparación estricta; destino inexistente es false', function () {
    ok(TR::permite(P::PENDIENTE, P::ACEPTADO, [TR::PRESTADOR]));
    ok(! TR::permite(P::PENDIENTE, P::ACEPTADO, [TR::CLIENTE]));
    ok(! TR::permite(P::PENDIENTE, 'volando', [TR::PRESTADOR, TR::CLIENTE, TR::SISTEMA, TR::MEDIADOR]));
    ok(! TR::permite(P::PENDIENTE, '0', [TR::PRESTADOR]));
});

// =======================================================================================
// 2. CambiarEstadoPedido — actoresDe / involucraDisputa / aplicar
// =======================================================================================
T::grupo('Caja blanca', 'CambiarEstadoPedido (actoresDe, involucraDisputa, aplicar)');

T::caso('BB-CE-01', 'actoresDe(null) = [sistema]', fn () => igual([TR::SISTEMA], CE::actoresDe(null, mk_pedido(P::COMPLETADO))));
T::caso('BB-CE-02', 'cliente del pedido = [cliente]', fn () => igual([TR::CLIENTE], CE::actoresDe(mk_user(10), mk_pedido(P::PENDIENTE))));
T::caso('BB-CE-03', 'prestador del pedido = [prestador]', fn () => igual([TR::PRESTADOR], CE::actoresDe(mk_user(20), mk_pedido(P::PENDIENTE))));
T::caso('BB-CE-04', 'usuario ajeno sin roles = []', fn () => igual([], CE::actoresDe(mk_user(30), mk_pedido(P::PENDIENTE))));
T::caso('BB-CE-05', 'mediador que NO es parte = [mediador]', fn () => igual([TR::MEDIADOR], CE::actoresDe(mk_user(40, ['mediador']), mk_pedido(P::EN_DISPUTA))));
T::caso('BB-CE-06', 'mediador que ES cliente del pedido pierde el rol de mediador', fn () => igual([TR::CLIENTE], CE::actoresDe(mk_user(10, ['mediador']), mk_pedido(P::EN_DISPUTA))));
T::caso('BB-CE-07', 'superadmin ajeno = [mediador]', fn () => igual([TR::MEDIADOR], CE::actoresDe(mk_user(50, ['superadmin']), mk_pedido(P::EN_DISPUTA))));
T::caso('BB-CE-08', 'rol admin (no mediador/superadmin) ajeno = []', fn () => igual([], CE::actoresDe(mk_user(60, ['admin']), mk_pedido(P::EN_DISPUTA))));
T::caso('BB-CE-09', 'pedido retenido por moderación: el cliente conserva su rol', fn () => igual([TR::CLIENTE], CE::actoresDe(mk_user(10), mk_pedido(P::PENDIENTE, 10, 20, P::MOD_EN_REVISION))));
T::caso('BB-CE-10', 'pedido retenido: el prestador queda sin rol (no sabe que existe)', fn () => igual([], CE::actoresDe(mk_user(20), mk_pedido(P::PENDIENTE, 10, 20, P::MOD_EN_REVISION))));
T::caso('BB-CE-11', 'pedido rechazado por moderación: prestador sin rol', fn () => igual([], CE::actoresDe(mk_user(20), mk_pedido(P::CANCELADO, 10, 20, P::MOD_RECHAZADO))));
T::caso('BB-CE-12', 'pedido aprobado por moderación: prestador sí ve el pedido', fn () => igual([TR::PRESTADOR], CE::actoresDe(mk_user(20), mk_pedido(P::PENDIENTE, 10, 20, P::MOD_APROBADO))));
T::caso('BB-CE-13', 'servicio sin perfil de prestador no rompe (nullsafe)', function () {
    $p = mk_pedido(P::PENDIENTE);
    $p->servicio = (object) ['perfilPrestador' => null];
    igual([], CE::actoresDe(mk_user(20), $p));
    $p->servicio = null;
    igual([], CE::actoresDe(mk_user(20), $p));
});
T::caso('BB-CE-14', 'involucraDisputa(): 4 combinaciones de la condición', function () {
    ok(CE::involucraDisputa(P::EN_DISPUTA, P::CONFIRMADO));
    ok(CE::involucraDisputa(P::COMPLETADO, P::EN_DISPUTA));
    ok(! CE::involucraDisputa(P::COMPLETADO, P::CONFIRMADO));
    ok(! CE::involucraDisputa(null, P::CONFIRMADO));
});

T::caso('BB-CE-20', 'aplicar(): transición válida actualiza estado y audita antes/después', function () {
    $p = mk_pedido(P::ACEPTADO);
    $r = (new CE())->aplicar($p, P::EN_PROGRESO, [TR::PRESTADOR]);
    igual(null, $r);
    igual(P::EN_PROGRESO, $p->estado);
    igual(1, count(P::$actualizaciones));
    igual('pedido.estado_cambiado', App\Support\Auditoria::$registros[0][0]);
    igual(['estado' => P::ACEPTADO], App\Support\Auditoria::$registros[0][3]);
    igual(P::EN_PROGRESO, App\Support\Auditoria::$registros[0][4]['estado']);
});

T::caso('BB-CE-21', 'aplicar(): transición inválida devuelve mensaje y NO escribe ni audita', function () {
    $p = mk_pedido(P::PENDIENTE);
    $r = (new CE())->aplicar($p, P::COMPLETADO, [TR::PRESTADOR]);
    ok(is_string($r) && str_contains($r, "'pendiente'") && str_contains($r, "'completado'"), 'mensaje: '.var_export($r, true));
    igual(P::PENDIENTE, $p->estado);
    igual([], P::$actualizaciones);
    igual([], App\Support\Auditoria::$registros);
});

T::caso('BB-CE-22', 'aplicar(): entrar a en_disputa a mano se rechaza aunque el actor y la bandera lo permitan', function () {
    banderas(false, false, true);
    $p = mk_pedido(P::COMPLETADO);
    $r = (new CE())->aplicar($p, P::EN_DISPUTA, [TR::CLIENTE]);
    ok(is_string($r) && str_contains($r, 'disputas'), 'mensaje: '.var_export($r, true));
    igual(P::COMPLETADO, $p->estado);
});

T::caso('BB-CE-23', 'aplicar(): el flujo de disputas (viaDisputa=true) sí puede entrar a en_disputa', function () {
    banderas(false, false, true);
    $p = mk_pedido(P::COMPLETADO);
    igual(null, (new CE())->aplicar($p, P::EN_DISPUTA, [TR::CLIENTE], true));
    igual(P::EN_DISPUTA, $p->estado);
});

T::caso('BB-CE-24', 'aplicar(): decide con el estado de la BD (bloqueado), no con el objeto en memoria', function () {
    $p = mk_pedido(P::ACEPTADO);       // en memoria sigue "aceptado"…
    P::$bd[$p->id] = P::CANCELADO;     // …pero otro proceso ya lo canceló
    $r = (new CE())->aplicar($p, P::EN_PROGRESO, [TR::PRESTADOR]);
    ok(is_string($r) && str_contains($r, "'cancelado'"), 'debió rechazar usando el estado real: '.var_export($r, true));
    igual([], P::$actualizaciones);
});

T::caso('BB-CE-25', 'aplicar(): si el pedido desaparece entre la carga y el bloqueo debe devolver error controlado (no excepción)', function () {
    $p = mk_pedido(P::ACEPTADO);
    unset(P::$bd[$p->id]);             // value('estado') devuelve null
    $r = (new CE())->aplicar($p, P::EN_PROGRESO, [TR::PRESTADOR]);
    ok(is_string($r), 'se esperaba un mensaje de error');
}, 'Baja');

T::caso('BB-CE-26', 'aplicar(): cada actor sólo puede ejecutar SUS transiciones (cliente no puede iniciar trabajo)', function () {
    $p = mk_pedido(P::ACEPTADO);
    ok(is_string((new CE())->aplicar($p, P::EN_PROGRESO, [TR::CLIENTE])));
    ok(is_string((new CE())->aplicar($p, P::EN_PROGRESO, [])));
    igual(P::ACEPTADO, $p->estado);
});

// --- Hallazgos de mínimo privilegio sobre el rol mediador ---------------------------
T::caso('BB-CE-30', 'Mínimo privilegio: un mediador ajeno NO debería tener rol en un pedido que no está en disputa (lectura vía GET /api/pedidos/{id})', function () {
    // PedidoApiController::show hace abort_if(actoresDe(...) === [], 404) y devuelve dirección y comentarios.
    foreach ([P::PENDIENTE, P::EN_PROGRESO, P::COMPLETADO, P::CONFIRMADO] as $estado) {
        $a = CE::actoresDe(mk_user(40, ['mediador']), mk_pedido($estado));
        igual([], $a, "mediador con acceso a pedido en '$estado'");
    }
}, 'Media');

T::caso('BB-CE-31', 'Mínimo privilegio: un mediador ajeno NO debería poder cancelar un pedido pagado que no está en disputa', function () {
    banderas(false, true, true);
    $p = mk_pedido(P::PAGADO);
    $actores = CE::actoresDe(mk_user(40, ['mediador']), $p);
    ok(! TR::permite($p->estado, P::CANCELADO, $actores), 'el mediador puede cancelar (y habilitar reembolso) sin disputa abierta');
}, 'Media');

// =======================================================================================
// 3. PedidoPolicy y AccesoChat — tablas de decisión (rol × estado)
// =======================================================================================
T::grupo('Caja blanca', 'PedidoPolicy y AccesoChat (tabla de decisión rol × estado)');

$roles = [
    'cliente'   => mk_user(10),
    'prestador' => mk_user(20),
    'ajeno'     => mk_user(30),
    'mediador'  => mk_user(40, ['mediador']),
];

T::caso('BB-PO-01', 'subirEvidencia(): 4 roles × 10 estados', function () use ($roles) {
    $pol = new PedidoPolicy();
    foreach (P::ESTADOS as $estado) {
        $esp = [
            'cliente'   => in_array($estado, [P::COMPLETADO, P::EN_DISPUTA], true),
            'prestador' => in_array($estado, [P::EN_PROGRESO, P::COMPLETADO], true),
            'ajeno'     => false,
            'mediador'  => false,
        ];
        foreach ($roles as $nombre => $u) {
            igual($esp[$nombre], $pol->subirEvidencia($u, mk_pedido($estado)), "$nombre / $estado");
        }
    }
});

T::caso('BB-PO-02', 'verEvidencias(): partes siempre; mediador sólo en en_disputa; ajeno nunca', function () use ($roles) {
    $pol = new PedidoPolicy();
    foreach (P::ESTADOS as $estado) {
        igual(true,  $pol->verEvidencias($roles['cliente'],   mk_pedido($estado)), "cliente / $estado");
        igual(true,  $pol->verEvidencias($roles['prestador'], mk_pedido($estado)), "prestador / $estado");
        igual(false, $pol->verEvidencias($roles['ajeno'],     mk_pedido($estado)), "ajeno / $estado");
        igual($estado === P::EN_DISPUTA, $pol->verEvidencias($roles['mediador'], mk_pedido($estado)), "mediador / $estado");
    }
});

T::caso('BB-PO-03', 'esCliente/esPrestador: identidad por id (no por rol)', function () {
    ok(PedidoPolicy::esCliente(mk_user(10), mk_pedido(P::PENDIENTE)));
    ok(! PedidoPolicy::esCliente(mk_user(11), mk_pedido(P::PENDIENTE)));
    ok(PedidoPolicy::esPrestador(mk_user(20), mk_pedido(P::PENDIENTE)));
    $p = mk_pedido(P::PENDIENTE);
    $p->servicio = null;
    ok(! PedidoPolicy::esPrestador(mk_user(20), $p));
});

T::caso('BB-AC-01', 'AccesoChat::esParte(): cliente sí; prestador salvo moderación; ajeno y mediador no', function () use ($roles) {
    foreach ([null, P::MOD_APROBADO, P::MOD_EN_REVISION, P::MOD_RECHAZADO] as $mod) {
        $p = fn () => mk_pedido(P::PENDIENTE, 10, 20, $mod);
        igual(true, AccesoChat::esParte($roles['cliente'], $p()), "cliente / mod=$mod");
        igual(! in_array($mod, [P::MOD_EN_REVISION, P::MOD_RECHAZADO], true), AccesoChat::esParte($roles['prestador'], $p()), "prestador / mod=$mod");
        igual(false, AccesoChat::esParte($roles['ajeno'], $p()), "ajeno / mod=$mod");
        igual(false, AccesoChat::esParte($roles['mediador'], $p()), "mediador / mod=$mod");
    }
});

T::caso('BB-AC-02', 'AccesoChat::puedeEscribir(): sólo estados activos y sin retención (cliente y prestador)', function () use ($roles) {
    $escribibles = [P::PENDIENTE, P::COTIZADO, P::ACEPTADO, P::PAGADO, P::EN_PROGRESO, P::COMPLETADO, P::EN_DISPUTA];
    foreach ([null, P::MOD_APROBADO, P::MOD_EN_REVISION, P::MOD_RECHAZADO] as $mod) {
        foreach (P::ESTADOS as $estado) {
            $activo  = in_array($estado, $escribibles, true);
            $retenido = $mod === P::MOD_EN_REVISION;
            $oculto   = in_array($mod, [P::MOD_EN_REVISION, P::MOD_RECHAZADO], true);
            igual($activo && ! $retenido, AccesoChat::puedeEscribir($roles['cliente'], mk_pedido($estado, 10, 20, $mod)), "cliente $estado mod=$mod");
            igual($activo && ! $oculto,   AccesoChat::puedeEscribir($roles['prestador'], mk_pedido($estado, 10, 20, $mod)), "prestador $estado mod=$mod");
            igual(false, AccesoChat::puedeEscribir($roles['ajeno'], mk_pedido($estado, 10, 20, $mod)), "ajeno $estado mod=$mod");
        }
    }
});

// =======================================================================================
// 4. Idempotencia
// =======================================================================================
T::grupo('Caja blanca', 'Idempotencia::clave / ejecutar');

function req_idem($clave, ?int $uid = 5): Request
{
    return new Request(cabeceras: $clave === null ? [] : ['Idempotency-Key' => $clave], usuario: $uid === null ? null : (object) ['id' => $uid]);
}

T::caso('BB-ID-01', 'clave(): sin cabecera → null', fn () => igual(null, Idempotencia::clave(req_idem(null))));
T::caso('BB-ID-02', 'clave(): 16 caracteres válidos → aceptada (límite inferior)', fn () => igual(str_repeat('a', 16), Idempotencia::clave(req_idem(str_repeat('a', 16)))));
T::caso('BB-ID-03', 'clave(): 15 caracteres → null (bajo el límite)', fn () => igual(null, Idempotencia::clave(req_idem(str_repeat('a', 15)))));
T::caso('BB-ID-04', 'clave(): 64 caracteres → aceptada (límite superior)', fn () => igual(str_repeat('b', 64), Idempotencia::clave(req_idem(str_repeat('b', 64)))));
T::caso('BB-ID-05', 'clave(): 65 caracteres → null (sobre el límite)', fn () => igual(null, Idempotencia::clave(req_idem(str_repeat('b', 65)))));
T::caso('BB-ID-06', 'clave(): UUID v4 de 36 caracteres → aceptada', fn () => igual('3f2504e0-4f89-41d3-9a0c-0305e82c3301', Idempotencia::clave(req_idem('3f2504e0-4f89-41d3-9a0c-0305e82c3301'))));
T::caso('BB-ID-07', 'clave(): caracteres fuera de [A-Za-z0-9-] (guion bajo, espacio, ñ, salto de línea) → null', function () {
    foreach (['abcd_efgh_ijkl_mnop', 'abcd efgh ijkl mnop', 'abcdéfghijklmnop12', "abcdefghijklmnop\n"] as $k) {
        igual(null, Idempotencia::clave(req_idem($k)), json_encode($k));
    }
}, 'Baja');
T::caso('BB-ID-08', 'clave(): cabecera no string (arreglo) → null', fn () => igual(null, Idempotencia::clave(req_idem(['x' => 'y']))));

T::caso('BB-ID-10', 'ejecutar(): sin clave la acción corre cada vez', function () {
    $n = 0;
    $f = function () use (&$n) { return ['pedido_id' => ++$n]; };
    Idempotencia::ejecutar(req_idem(null), 'a', $f);
    Idempotencia::ejecutar(req_idem(null), 'a', $f);
    igual(2, $n);
    igual(0, Cache::$bloqueos, 'sin clave no debe tomar candado');
});

T::caso('BB-ID-11', 'ejecutar(): con clave corre UNA vez; el reintento devuelve lo guardado con duplicado=true', function () {
    $n = 0;
    $f = function () use (&$n) { return ['pedido_id' => ++$n]; };
    $r1 = Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f);
    $r2 = Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f);
    igual(1, $n);
    igual(['pedido_id' => 1], $r1);
    igual(['pedido_id' => 1, 'duplicado' => true], $r2);
    igual(2, Cache::$bloqueos, 'cada llamada toma el candado');
});

T::caso('BB-ID-12', 'ejecutar(): la misma clave de OTRO usuario no se reutiliza (evita fuga entre cuentas)', function () {
    $n = 0;
    $f = function () use (&$n) { return ['pedido_id' => ++$n]; };
    Idempotencia::ejecutar(req_idem(str_repeat('k', 20), 5), 'a', $f);
    $r = Idempotencia::ejecutar(req_idem(str_repeat('k', 20), 6), 'a', $f);
    igual(2, $n);
    ok(! isset($r['duplicado']));
});

T::caso('BB-ID-13', 'ejecutar(): la misma clave en otro ámbito (endpoint) no se reutiliza', function () {
    $n = 0;
    $f = function () use (&$n) { return ['x' => ++$n]; };
    Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'api.pedidos.store', $f);
    Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'mensajes.store', $f);
    igual(2, $n);
});

T::caso('BB-ID-14', 'ejecutar(): si la acción lanza excepción NO se guarda resultado y el reintento puede ejecutarse', function () {
    $intentos = 0;
    $f = function () use (&$intentos) {
        if (++$intentos === 1) { throw new RuntimeException('falló'); }
        return ['ok' => true];
    };
    try { Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f); ok(false, 'debió propagar'); } catch (RuntimeException) {}
    $r = Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f);
    igual(['ok' => true], $r);
    igual(2, $intentos);
});

T::caso('BB-ID-15', 'ejecutar(): resultado vacío [] también se considera procesado', function () {
    $n = 0;
    $f = function () use (&$n) { $n++; return []; };
    Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f);
    $r = Idempotencia::ejecutar(req_idem(str_repeat('k', 20)), 'a', $f);
    igual(1, $n);
    igual(['duplicado' => true], $r);
});

T::caso('BB-ID-16', 'ejecutar(): clave mal formada se ignora y el efecto SE REPITE (comportamiento documentado)', function () {
    $n = 0;
    $f = function () use (&$n) { return ['pedido_id' => ++$n]; };
    Idempotencia::ejecutar(req_idem('corta'), 'a', $f);
    Idempotencia::ejecutar(req_idem('corta'), 'a', $f);
    igual(2, $n);   // informativo: ver observación OB-04 del informe
});

// =======================================================================================
// 5. LiberarPago::desglose — aritmética de dinero
// =======================================================================================
T::grupo('Caja blanca', 'LiberarPago::desglose (comisión y neto)');

T::caso('BB-LP-01', '12 % de 500.00 → comisión 60.00 / neto 440.00', function () {
    config(['marketplace.comision_porcentaje' => 12.0]);
    igual(['comision' => 60.0, 'neto' => 440.0], LiberarPago::desglose(500.00));
});
T::caso('BB-LP-02', 'porcentaje 0 → comisión 0 y neto = monto', function () {
    config(['marketplace.comision_porcentaje' => 0]);
    igual(['comision' => 0.0, 'neto' => 123.45], LiberarPago::desglose(123.45));
});
T::caso('BB-LP-03', 'porcentaje 100 → neto 0', function () {
    config(['marketplace.comision_porcentaje' => 100]);
    igual(['comision' => 80.0, 'neto' => 0.0], LiberarPago::desglose(80.0));
});
T::caso('BB-LP-04', 'porcentaje negativo se acota a 0; mayor a 100 se acota a 100; null cuenta como 0', function () {
    config(['marketplace.comision_porcentaje' => -5]);
    igual(['comision' => 0.0, 'neto' => 50.0], LiberarPago::desglose(50.0));
    config(['marketplace.comision_porcentaje' => 250]);
    igual(['comision' => 50.0, 'neto' => 0.0], LiberarPago::desglose(50.0));
    config(['marketplace.comision_porcentaje' => null]);
    igual(['comision' => 0.0, 'neto' => 50.0], LiberarPago::desglose(50.0));
});
T::caso('BB-LP-05', 'monto 0 → todo 0', function () {
    igual(['comision' => 0.0, 'neto' => 0.0], LiberarPago::desglose(0.0));
});
T::caso('BB-LP-06', 'redondeo a centavos: 0.01 al 12 % → comisión 0.00 y neto 0.01', function () {
    igual(['comision' => 0.0, 'neto' => 0.01], LiberarPago::desglose(0.01));
});
T::caso('BB-LP-07', 'invariante: comisión + neto = monto, en centavos exactos (50 000 montos × 5 porcentajes)', function () {
    mt_srand(42);
    foreach ([0, 5, 12, 12.5, 33.33] as $pct) {
        config(['marketplace.comision_porcentaje' => $pct]);
        for ($i = 0; $i < 10000; $i++) {
            $centavos = mt_rand(1, 99999999);
            $monto = $centavos / 100;
            $r = LiberarPago::desglose($monto);
            $suma = (int) round($r['comision'] * 100) + (int) round($r['neto'] * 100);
            igual($centavos, $suma, "monto=$monto pct=$pct");
            ok($r['neto'] >= 0 && $r['comision'] >= 0, "negativo con monto=$monto pct=$pct");
        }
    }
});

// =======================================================================================
// 6. MercadoPagoService::firmaValida
// =======================================================================================
T::grupo('Caja blanca', 'MercadoPagoService::firmaValida (HMAC del webhook)');

function firmar(string $secreto, string $dataId, string $requestId, string $ts): string
{
    $plantilla = ($dataId !== '' ? "id:{$dataId};" : '').($requestId !== '' ? "request-id:{$requestId};" : '')."ts:{$ts};";
    return hash_hmac('sha256', $plantilla, $secreto);
}

function req_mp(string $cabFirma, ?string $requestId = 'req-1', array $consulta = ['data_id' => '123456'], array $cuerpo = []): Request
{
    $cab = ['x-signature' => $cabFirma];
    if ($requestId !== null) { $cab['x-request-id'] = $requestId; }
    return new Request(cabeceras: $cab, consulta: $consulta, cuerpo: $cuerpo);
}

T::caso('BB-MP-01', 'sin secreto configurado no se verifica la firma (acepta todo)', function () {
    config(['services.mercadopago.webhook_secret' => null]);
    ok((new MercadoPagoService())->firmaValida(new Request()));
    config(['services.mercadopago.webhook_secret' => '   ']);
    ok((new MercadoPagoService())->firmaValida(new Request()));
});
T::caso('BB-MP-02', 'firma correcta → válida', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) (time() * 1000);
    ok((new MercadoPagoService())->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', '123456', 'req-1', $ts))));
});
T::caso('BB-MP-03', 'v1 alterado (un carácter) → inválida', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) (time() * 1000);
    $v1 = firmar('s3cr3to', '123456', 'req-1', $ts);
    $v1[0] = $v1[0] === 'a' ? 'b' : 'a';
    ok(! (new MercadoPagoService())->firmaValida(req_mp("ts=$ts,v1=$v1")));
});
T::caso('BB-MP-04', 'sin cabecera / sin v1 / sin ts → inválida', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $svc = new MercadoPagoService();
    $ts = (string) (time() * 1000);
    ok(! $svc->firmaValida(req_mp('')));
    ok(! $svc->firmaValida(req_mp("ts=$ts")));
    ok(! $svc->firmaValida(req_mp('v1='.firmar('s3cr3to', '123456', 'req-1', $ts))));
    ok(! $svc->firmaValida(req_mp('basura-sin-formato')));
});
T::caso('BB-MP-05', 'ts, data_id o secreto distintos → inválida', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $svc = new MercadoPagoService();
    $ts = (string) (time() * 1000);
    $v1 = firmar('s3cr3to', '123456', 'req-1', $ts);
    ok(! $svc->firmaValida(req_mp('ts='.($ts + 1).",v1=$v1")));
    ok(! $svc->firmaValida(req_mp("ts=$ts,v1=$v1", 'req-1', ['data_id' => '999999'])));
    ok(! $svc->firmaValida(req_mp("ts=$ts,v1=".firmar('otro-secreto', '123456', 'req-1', $ts))));
    ok(! $svc->firmaValida(req_mp("ts=$ts,v1=$v1", 'req-OTRO')));
});
T::caso('BB-MP-06', 'data_id se normaliza a minúsculas antes de firmar', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) (time() * 1000);
    ok((new MercadoPagoService())->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', 'abc123', 'req-1', $ts), 'req-1', ['data_id' => 'ABC123'])));
});
T::caso('BB-MP-07', 'sin data_id en la query usa data.id del cuerpo; sin ninguno, omite el segmento', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $svc = new MercadoPagoService();
    $ts = (string) (time() * 1000);
    ok($svc->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', '777', 'req-1', $ts), 'req-1', [], ['data' => ['id' => '777']])));
    ok($svc->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', '', 'req-1', $ts), 'req-1', [])));
});
T::caso('BB-MP-08', 'sin x-request-id la plantilla omite ese segmento', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) (time() * 1000);
    ok((new MercadoPagoService())->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', '123456', '', $ts), null)));
});
T::caso('BB-MP-09', 'espacios alrededor de las partes de la cabecera se toleran', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) (time() * 1000);
    ok((new MercadoPagoService())->firmaValida(req_mp("ts=$ts , v1=".firmar('s3cr3to', '123456', 'req-1', $ts))));
});
T::caso('BB-MP-10', 'anti-repetición: una firma legítima de hace un año NO debería aceptarse', function () {
    config(['services.mercadopago.webhook_secret' => 's3cr3to']);
    $ts = (string) ((time() - 365 * 86400) * 1000);
    ok(! (new MercadoPagoService())->firmaValida(req_mp("ts=$ts,v1=".firmar('s3cr3to', '123456', 'req-1', $ts))), 'se aceptó una notificación con ts de hace 365 días (repetición posible)');
}, 'Baja');

// =======================================================================================
// 7. FiltroContenido / ModeracionPedidos
// =======================================================================================
T::grupo('Caja blanca', 'FiltroContenido::evaluar/normalizar y ModeracionPedidos::evaluar');

T::caso('BB-FC-01', 'sin textos, textos nulos o en blanco → limpio', function () {
    igual(['nivel' => FC::LIMPIO, 'categorias' => []], FC::evaluar([], CATS));
    igual(['nivel' => FC::LIMPIO, 'categorias' => []], FC::evaluar([null, '', "  \n "], CATS));
});
T::caso('BB-FC-02', 'sin categorías → limpio aunque el texto sea grave', fn () => igual(FC::LIMPIO, FC::evaluar(['vendo cocaína'], [])['nivel']));
T::caso('BB-FC-03', 'texto normal → limpio (incluye números de dirección)', function () {
    igual(FC::LIMPIO, FC::evaluar(['Calle Hidalgo 123, colonia Centro, depto 4B', 'Fuga de agua en la cocina, llegar después de las 5 pm'], CATS)['nivel']);
});
T::caso('BB-FC-04', 'palabra de bloqueo → bloqueo con su categoría', fn () => igual(['nivel' => FC::BLOQUEO, 'categorias' => ['drogas']], FC::evaluar(['necesito cocaína urgente'], CATS)));
T::caso('BB-FC-05', 'palabra de revisión → revisión', fn () => igual(['nivel' => FC::REVISION, 'categorias' => ['armas']], FC::evaluar(['traigo un cuchillo de cocina'], CATS)));
T::caso('BB-FC-06', 'bloqueo gana a revisión y sólo se listan las categorías del nivel más grave', function () {
    igual(['nivel' => FC::BLOQUEO, 'categorias' => ['drogas']], FC::evaluar(['pistola? no, solo polvo blanco y marihuana'], ['drogas' => CATS['drogas'], 'x' => ['revision' => ['pistola']]]));
});
T::caso('BB-FC-07', 'varias categorías de bloqueo se acumulan', function () {
    $r = FC::evaluar(['cocaina y una bomba'], CATS);
    igual(FC::BLOQUEO, $r['nivel']);
    iguales_conjunto(['drogas', 'explosivos'], $r['categorias']);
});
T::caso('BB-FC-08', 'palabra completa: "alarma" no dispara "arma"; plural simple sí', function () {
    igual(FC::LIMPIO, FC::evaluar(['instalar alarma y armario'], CATS)['nivel']);
    igual(FC::BLOQUEO, FC::evaluar(['dos armas'], CATS)['nivel']);
    igual(FC::BLOQUEO, FC::evaluar(['las pistolas'], CATS)['nivel']);
});
T::caso('BB-FC-09', 'evasiones simples: mayúsculas, acentos, signos, letras separadas, sustitución numérica', function () {
    foreach (['COCAINA', 'CoCaÍnA', 'c.o.c.a.i.n.a', 'c o c a i n a', 'c-o-c-a-i-n-a', 'c0ca1na', 'm4r1hu4n4', 'D.R.O.G.A', 'dr0g4'] as $t) {
        igual(FC::BLOQUEO, FC::evaluar([$t], CATS)['nivel'], "texto: $t");
    }
});
T::caso('BB-FC-10', 'se evalúan todos los campos (dirección limpia + comentario grave)', function () {
    igual(FC::BLOQUEO, FC::evaluar(['Calle 5 de Mayo 10', 'tengo una pistola'], CATS)['nivel']);
});
T::caso('BB-FC-11', 'frases vacías o sólo signos en la configuración se ignoran (no disparan siempre)', function () {
    igual(FC::LIMPIO, FC::evaluar(['hola mundo'], ['x' => ['bloqueo' => ['', '!!!', '...'], 'revision' => ['  ']]])['nivel']);
});
T::caso('BB-FC-12', 'acepta iterables (generador) y descarta valores que no son texto', function () {
    $gen = (function () { yield 123; yield null; yield ['x']; yield 'una pistola'; })();
    igual(FC::BLOQUEO, FC::evaluar($gen, CATS)['nivel']);
});
T::caso('BB-FC-13', 'normalizar(): minúsculas, sin acentos, ñ→n, signos→espacio, colapsa espacios', function () {
    igual('nandu cafe', FC::normalizar('  ÑANDÚ,,,  CAFÉ!! '));
    igual('cocaina', FC::normalizar('c0ca1na', true));
    igual('c0ca1na', FC::normalizar('c0ca1na', false));
});
T::caso('BB-FC-14', 'claves de categoría numéricas se devuelven como string', function () {
    $r = FC::evaluar(['pistola'], [7 => ['bloqueo' => ['pistola']]]);
    igual(['7'], $r['categorias']);
});

T::caso('BB-MO-01', 'ModeracionPedidos::evaluar(): deshabilitada → limpio aunque haya contenido grave', function () {
    config(['marketplace.moderacion.habilitada' => false, 'marketplace.moderacion.categorias' => CATS]);
    igual(FC::LIMPIO, MP::evaluar('Calle 1', 'cocaína')['nivel']);
});
T::caso('BB-MO-02', 'ModeracionPedidos::evaluar(): habilitada usa las categorías configuradas (dirección y comentarios)', function () {
    config(['marketplace.moderacion.habilitada' => true, 'marketplace.moderacion.categorias' => CATS]);
    igual(FC::BLOQUEO, MP::evaluar('Calle 1', 'cocaína')['nivel']);
    igual(FC::BLOQUEO, MP::evaluar('bomba 12', null)['nivel']);
    igual(FC::LIMPIO, MP::evaluar('Calle 1', null)['nivel']);
    igual(FC::LIMPIO, MP::evaluar(null, null)['nivel']);
});
T::caso('BB-MO-03', 'ModeracionPedidos::evaluar(): habilitada sin categorías configuradas → limpio', function () {
    config(['marketplace.moderacion.habilitada' => true]);
    igual(FC::LIMPIO, MP::evaluar('x', 'cocaína')['nivel']);
});

// --- Robustez frente a Unicode (la doc promete "ignorar acentos y signos") -----------
T::caso('BB-FC-20', 'Unicode: acento DESCOMPUESTO (NFD) no debe evadir el filtro ("cocaína" = i + U+0301)', function () {
    igual(FC::BLOQUEO, FC::evaluar(["coca"."i\u{0301}"."na"], CATS)['nivel'], 'el acento combinante se convierte en espacio y parte la palabra');
}, 'Media');
T::caso('BB-FC-21', 'Unicode: carácter de ancho cero (U+200B) dentro de la palabra no debe evadir el filtro', function () {
    igual(FC::BLOQUEO, FC::evaluar(["coca\u{200B}ina"], CATS)['nivel']);
}, 'Media');
T::caso('BB-FC-22', 'Unicode: guion suave (U+00AD) dentro de la palabra no debe evadir el filtro', function () {
    igual(FC::BLOQUEO, FC::evaluar(["pis\u{00AD}tola"], CATS)['nivel']);
}, 'Media');
T::caso('BB-FC-23', 'Unicode: letras de ancho completo ("ｃｏｃａｉｎａ") no deberían evadir el filtro', function () {
    igual(FC::BLOQUEO, FC::evaluar(["ｃｏｃａｉｎａ"], CATS)['nivel']);
}, 'Baja');
T::caso('BB-FC-24', 'Unicode: homóglifo cirílico ("cocаina" con а U+0430) no debería evadir el filtro', function () {
    igual(FC::BLOQUEO, FC::evaluar(["coc\u{0430}ina"], CATS)['nivel']);
}, 'Baja');

T::caso('BB-FC-25', 'Letras separadas junto a una palabra de 1 letra ("vendo y c o c a i n a") siguen siendo detectadas', function () {
    igual(FC::BLOQUEO, FC::evaluar(['vendo y c o c a i n a'], CATS)['nivel'], 'la "y" se pega a la palabra reconstruida: "ycocaina"');
}, 'Alta');
T::caso('BB-FC-26', 'Letras separadas seguidas de un número ("c o c a i n a 2") siguen siendo detectadas', function () {
    igual(FC::BLOQUEO, FC::evaluar(['c o c a i n a 2'], CATS)['nivel']);
    igual(FC::BLOQUEO, FC::evaluar(['Calle 1 . c o c a i n a'], CATS)['nivel'], 'dirección que termina en un dígito + texto con letras separadas');
}, 'Alta');
T::caso('BB-FC-27', 'Evasión combinada (letras separadas + números por letras: "c 0 c a 1 n a")', function () {
    igual(FC::BLOQUEO, FC::evaluar(['c 0 c a 1 n a'], CATS)['nivel'], 'la unión de letras sólo se aplica a la variante sin sustituciones');
}, 'Media');

T::caso('BB-FC-30', 'Rendimiento: texto de 1 000 caracteres (límite del campo) se evalúa en < 100 ms', function () {
    $t0 = microtime(true);
    FC::evaluar([str_repeat('a ', 500), str_repeat('b', 255)], CATS);
    $ms = (microtime(true) - $t0) * 1000;
    ok($ms < 100, sprintf('tardó %.1f ms', $ms));
});
T::caso('BB-FC-31', 'Robustez: un error de PCRE por texto enorme no debe hacer que el filtro "falle abierto"', function () {
    // Relleno grande + palabra grave al final. Si preg_* devuelve false/null, el filtro lo trataría como limpio.
    $texto = str_repeat('a ', 400000).' pistola';
    $r = FC::evaluar([$texto], CATS);
    igual(FC::BLOQUEO, $r['nivel'], 'preg_last_error='.preg_last_error_msg());
}, 'Baja');
