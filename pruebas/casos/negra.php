<?php
/**
 * CAJA NEGRA: los casos salen de los requisitos (RF-22, RF-24, RF-26, RF-38, RF-49...) y de las
 * historias de usuario, NO de la estructura interna. Sólo se usa la interfaz pública de cada
 * componente y el resultado se compara con un oráculo independiente.
 */

use App\Actions\Pagos\LiberarPago;
use App\Models\Pedido as P;
use App\Policies\PedidoPolicy;
use App\Support\Chat\AccesoChat;
use App\Support\Idempotencia;
use App\Support\Moderacion\FiltroContenido as FC;
use App\Support\Moderacion\ModeracionPedidos as MP;
use App\Support\Pedidos\TransicionesPedido as TR;

function puede(string $desde, string $a, string $actor): bool
{
    return TR::permite($desde, $a, [$actor]);
}

// =======================================================================================
// A. Flujo del pedido (RF-24, RF-26, RF-38): transición de estados e historias de usuario
// =======================================================================================
T::grupo('Caja negra', 'Flujo del pedido (RF-24/26/38) — transición de estados');

T::caso('CN-ES-01', 'Flujo feliz con la configuración por defecto: solicitar → aceptar → trabajar → completar → confirmar', function () {
    banderas(false, false, false);
    ok(puede(P::PENDIENTE,   P::ACEPTADO,    TR::PRESTADOR), 'el prestador acepta');
    ok(puede(P::ACEPTADO,    P::EN_PROGRESO, TR::PRESTADOR), 'el prestador inicia');
    ok(puede(P::EN_PROGRESO, P::COMPLETADO,  TR::PRESTADOR), 'el prestador completa');
    ok(puede(P::COMPLETADO,  P::CONFIRMADO,  TR::CLIENTE),   'el cliente confirma');
});
T::caso('CN-ES-02', 'Flujo completo con cotizaciones + escrow + disputas habilitados', function () {
    banderas(true, true, true);
    ok(puede(P::PENDIENTE,   P::COTIZADO,    TR::PRESTADOR));
    ok(puede(P::COTIZADO,    P::ACEPTADO,    TR::CLIENTE));
    ok(puede(P::ACEPTADO,    P::PAGADO,      TR::SISTEMA));
    ok(puede(P::PAGADO,      P::EN_PROGRESO, TR::PRESTADOR));
    ok(puede(P::EN_PROGRESO, P::COMPLETADO,  TR::PRESTADOR));
    ok(puede(P::COMPLETADO,  P::CONFIRMADO,  TR::SISTEMA), 'RF-26: confirmación automática al vencer el plazo');
});
T::caso('CN-ES-03', 'Disputa: el cliente la abre desde completado y sólo un mediador la resuelve (confirmar o reembolsar)', function () {
    banderas(false, false, true);
    ok(puede(P::COMPLETADO, P::EN_DISPUTA, TR::CLIENTE));
    ok(! puede(P::COMPLETADO, P::EN_DISPUTA, TR::PRESTADOR), 'el prestador no abre disputas');
    ok(puede(P::EN_DISPUTA, P::CONFIRMADO, TR::MEDIADOR));
    ok(puede(P::EN_DISPUTA, P::CANCELADO,  TR::MEDIADOR));
    foreach ([TR::CLIENTE, TR::PRESTADOR, TR::SISTEMA] as $a) {
        ok(! puede(P::EN_DISPUTA, P::CONFIRMADO, $a), "$a no debe resolver una disputa");
        ok(! puede(P::EN_DISPUTA, P::CANCELADO,  $a), "$a no debe resolver una disputa");
    }
});
T::caso('CN-ES-04', 'El cliente nunca puede iniciar ni completar el trabajo (en ninguna configuración)', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        foreach (P::ESTADOS as $s) {
            ok(! puede($s, P::EN_PROGRESO, TR::CLIENTE), "cliente inicia desde $s");
            ok(! puede($s, P::COMPLETADO,  TR::CLIENTE), "cliente completa desde $s");
        }
    }
});
T::caso('CN-ES-05', 'El prestador nunca puede confirmar su propio trabajo, abrir disputa ni marcar pagado', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        foreach (P::ESTADOS as $s) {
            foreach ([P::CONFIRMADO, P::EN_DISPUTA, P::PAGADO] as $destino) {
                ok(! puede($s, $destino, TR::PRESTADOR), "prestador {$s}→$destino");
            }
        }
    }
});
T::caso('CN-ES-06', 'Estados finales (rechazado, confirmado, cancelado): nadie puede sacar el pedido de ahí', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        foreach ([P::RECHAZADO, P::CONFIRMADO, P::CANCELADO] as $final) {
            foreach (P::ESTADOS as $destino) {
                foreach ([TR::CLIENTE, TR::PRESTADOR, TR::MEDIADOR, TR::SISTEMA] as $a) {
                    ok(! puede($final, $destino, $a), "$a: {$final}→$destino");
                }
            }
        }
    }
});
T::caso('CN-ES-07', 'Nadie salta pasos: desde pendiente no se llega directo a en_progreso/completado/confirmado/pagado/en_disputa', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        foreach ([P::EN_PROGRESO, P::COMPLETADO, P::CONFIRMADO, P::PAGADO, P::EN_DISPUTA] as $destino) {
            foreach ([TR::CLIENTE, TR::PRESTADOR, TR::MEDIADOR, TR::SISTEMA] as $a) {
                ok(! puede(P::PENDIENTE, $destino, $a), "$a: pendiente→$destino");
            }
        }
    }
});
T::caso('CN-ES-08', 'Sólo el cliente o el sistema confirman un trabajo completado (RF-26)', function () {
    ok(puede(P::COMPLETADO, P::CONFIRMADO, TR::CLIENTE));
    ok(puede(P::COMPLETADO, P::CONFIRMADO, TR::SISTEMA));
    ok(! puede(P::COMPLETADO, P::CONFIRMADO, TR::PRESTADOR));
    ok(! puede(P::COMPLETADO, P::CONFIRMADO, TR::MEDIADOR));
});
T::caso('CN-ES-09', 'Módulos apagados: sin disputas nadie llega a en_disputa; sin escrow nadie marca pagado; sin cotizaciones nadie cotiza', function () {
    banderas(false, false, false);
    foreach (P::ESTADOS as $s) {
        foreach ([TR::CLIENTE, TR::PRESTADOR, TR::MEDIADOR, TR::SISTEMA] as $a) {
            ok(! puede($s, P::EN_DISPUTA, $a), "en_disputa desde $s por $a");
            ok(! puede($s, P::PAGADO, $a), "pagado desde $s por $a");
            ok(! puede($s, P::COTIZADO, $a), "cotizado desde $s por $a");
        }
    }
});
T::caso('CN-ES-10', 'Historias de la solicitud: el prestador rechaza (no cancela); el cliente cancela (no rechaza)', function () {
    banderas(false, false, false);
    ok(puede(P::PENDIENTE, P::RECHAZADO, TR::PRESTADOR));
    ok(! puede(P::PENDIENTE, P::RECHAZADO, TR::CLIENTE));
    ok(puede(P::PENDIENTE, P::CANCELADO, TR::CLIENTE));
    ok(! puede(P::PENDIENTE, P::CANCELADO, TR::PRESTADOR));
});

/** Estados alcanzables desde "pendiente" usando cualquier actor. */
function alcanzables(): array
{
    $vistos = [P::PENDIENTE];
    $cola = [P::PENDIENTE];
    $mapa = TR::mapa();
    while ($cola) {
        $s = array_shift($cola);
        foreach (array_keys($mapa[$s] ?? []) as $n) {
            if (! in_array($n, $vistos, true)) { $vistos[] = $n; $cola[] = $n; }
        }
    }
    return $vistos;
}

T::caso('CN-ES-11', 'Alcanzabilidad: en cada configuración se llega exactamente a los estados que esa configuración promete', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        $esp = [P::PENDIENTE, P::RECHAZADO, P::CANCELADO, P::ACEPTADO, P::EN_PROGRESO, P::COMPLETADO, P::CONFIRMADO];
        if ($c) { $esp[] = P::COTIZADO; }
        if ($e) { $esp[] = P::PAGADO; }
        if ($d) { $esp[] = P::EN_DISPUTA; }
        iguales_conjunto($esp, alcanzables(), "cot=$c esc=$e dis=$d");
    }
});
T::caso('CN-ES-12', 'Sin callejones sin salida: todo estado alcanzable que no es final tiene al menos una salida', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        foreach (alcanzables() as $s) {
            if (in_array($s, P::FINALES, true)) { continue; }
            ok(TR::permitidas($s, [TR::CLIENTE, TR::PRESTADOR, TR::MEDIADOR, TR::SISTEMA]) !== [], "'$s' sin salidas (cot=$c esc=$e dis=$d)");
        }
    }
});
T::caso('CN-ES-13', 'Todo pedido puede terminar en un estado final desde cualquier estado alcanzable (el flujo siempre cierra)', function () use ($combos) {
    foreach ($combos as [$c, $e, $d]) {
        banderas($c, $e, $d);
        $mapa = TR::mapa();
        foreach (alcanzables() as $s) {
            $vistos = [$s]; $cola = [$s]; $llegaFinal = in_array($s, P::FINALES, true);
            while ($cola && ! $llegaFinal) {
                $x = array_shift($cola);
                foreach (array_keys($mapa[$x] ?? []) as $n) {
                    if (in_array($n, P::FINALES, true)) { $llegaFinal = true; break; }
                    if (! in_array($n, $vistos, true)) { $vistos[] = $n; $cola[] = $n; }
                }
            }
            ok($llegaFinal, "desde '$s' no se llega a un estado final");
        }
    }
});

// =======================================================================================
// B. Evidencias y chat (RF-22, RF-49): historias de usuario
// =======================================================================================
T::grupo('Caja negra', 'Evidencias y chat del pedido (RF-22, RF-49)');

$cliente = mk_user(10); $prestador = mk_user(20); $ajeno = mk_user(30); $mediador = mk_user(40, ['mediador']);

T::caso('CN-AC-01', 'El prestador puede subir evidencia mientras trabaja o al terminar, pero no antes de aceptar ni después de confirmar', function () use ($prestador) {
    $pol = new PedidoPolicy();
    foreach ([P::EN_PROGRESO, P::COMPLETADO] as $s) { ok($pol->subirEvidencia($prestador, mk_pedido($s)), $s); }
    foreach ([P::PENDIENTE, P::ACEPTADO, P::CONFIRMADO, P::CANCELADO, P::RECHAZADO] as $s) { ok(! $pol->subirEvidencia($prestador, mk_pedido($s)), $s); }
});
T::caso('CN-AC-02', 'El cliente sólo aporta evidencia para respaldar una reclamación (completado / en disputa)', function () use ($cliente) {
    $pol = new PedidoPolicy();
    foreach ([P::COMPLETADO, P::EN_DISPUTA] as $s) { ok($pol->subirEvidencia($cliente, mk_pedido($s)), $s); }
    foreach ([P::PENDIENTE, P::EN_PROGRESO, P::CONFIRMADO, P::CANCELADO] as $s) { ok(! $pol->subirEvidencia($cliente, mk_pedido($s)), $s); }
});
T::caso('CN-AC-03', 'Un tercero ajeno al pedido nunca ve ni sube evidencia, en ningún estado', function () use ($ajeno) {
    $pol = new PedidoPolicy();
    foreach (P::ESTADOS as $s) {
        ok(! $pol->verEvidencias($ajeno, mk_pedido($s)), "ve en $s");
        ok(! $pol->subirEvidencia($ajeno, mk_pedido($s)), "sube en $s");
    }
});
T::caso('CN-AC-04', 'RF-49 mínimo privilegio: el mediador ve evidencia SÓLO mientras hay disputa y nunca la sube', function () use ($mediador) {
    $pol = new PedidoPolicy();
    foreach (P::ESTADOS as $s) {
        igual($s === P::EN_DISPUTA, $pol->verEvidencias($mediador, mk_pedido($s)), "ve en $s");
        ok(! $pol->subirEvidencia($mediador, mk_pedido($s)), "sube en $s");
    }
});
T::caso('CN-AC-05', 'Un mediador que es parte del pedido no obtiene privilegios extra por su rol', function () {
    $pol = new PedidoPolicy();
    $mediadorCliente = mk_user(10, ['mediador']);   // es el cliente del pedido
    ok(! $pol->subirEvidencia($mediadorCliente, mk_pedido(P::EN_PROGRESO)), 'como cliente no sube en en_progreso');
    ok($pol->subirEvidencia($mediadorCliente, mk_pedido(P::COMPLETADO)), 'como cliente sí en completado');
});
T::caso('CN-AC-06', 'Chat: es de sólo lectura cuando el pedido está confirmado, cancelado o rechazado', function () use ($cliente, $prestador) {
    foreach ([P::CONFIRMADO, P::CANCELADO, P::RECHAZADO] as $s) {
        ok(! AccesoChat::puedeEscribir($cliente, mk_pedido($s)), "cliente en $s");
        ok(! AccesoChat::puedeEscribir($prestador, mk_pedido($s)), "prestador en $s");
        ok(AccesoChat::esParte($cliente, mk_pedido($s)), "cliente sigue pudiendo leer en $s");
    }
});
T::caso('CN-AC-07', 'Chat: durante todo el trabajo (hasta en disputa) ambas partes pueden escribir', function () use ($cliente, $prestador) {
    foreach ([P::PENDIENTE, P::ACEPTADO, P::EN_PROGRESO, P::COMPLETADO, P::EN_DISPUTA] as $s) {
        ok(AccesoChat::puedeEscribir($cliente, mk_pedido($s)), "cliente en $s");
        ok(AccesoChat::puedeEscribir($prestador, mk_pedido($s)), "prestador en $s");
    }
});
T::caso('CN-AC-08', 'Chat: el prestador no participa en un pedido retenido o rechazado por moderación; el cliente sí lo ve', function () use ($cliente, $prestador) {
    foreach ([P::MOD_EN_REVISION, P::MOD_RECHAZADO] as $m) {
        ok(! AccesoChat::esParte($prestador, mk_pedido(P::PENDIENTE, 10, 20, $m)), "prestador mod=$m");
        ok(AccesoChat::esParte($cliente, mk_pedido(P::PENDIENTE, 10, 20, $m)), "cliente mod=$m");
    }
    ok(! AccesoChat::puedeEscribir($cliente, mk_pedido(P::PENDIENTE, 10, 20, P::MOD_EN_REVISION)), 'nadie escribe mientras está en revisión');
});
T::caso('CN-AC-09', 'Chat: ni un ajeno ni un mediador participan en la conversación', function () use ($ajeno, $mediador) {
    foreach ([$ajeno, $mediador] as $u) {
        foreach (P::ESTADOS as $s) {
            ok(! AccesoChat::esParte($u, mk_pedido($s)), "usuario {$u->id} en $s");
        }
    }
});

// =======================================================================================
// C. Filtro de seguridad de solicitudes — partición de equivalencia
// =======================================================================================
T::grupo('Caja negra', 'Filtro de contenido de solicitudes — partición de equivalencia');

$filas = [
    // [texto, nivel esperado, clase de equivalencia]
    ['Fuga de agua en el baño, necesito un plomero hoy',                    FC::LIMPIO,   'E1 legítimo'],
    ['Instalación de alarma y cámaras en mi casa',                          FC::LIMPIO,   'E1 legítimo ("alarma" ≠ "arma")'],
    ['Armando Pérez, depto 5, interior 12',                                 FC::LIMPIO,   'E1 legítimo (nombre propio)'],
    ['Reparar cañería en Av. Niños Héroes #1204, col. Peñón',               FC::LIMPIO,   'E1 legítimo (ñ, acentos, número)'],
    ['Cambiar bombillas LED en la sala',                                    FC::LIMPIO,   'E1 legítimo ("bombilla" ≠ "bomba")'],
    ['Pintar el armario de la recámara',                                    FC::LIMPIO,   'E1 legítimo ("armario" ≠ "arma")'],
    ['Instalar contactos; llegar a las 5 pm, tel 222 123 4567',             FC::LIMPIO,   'E1 legítimo (muchos números)'],
    ['',                                                                    FC::LIMPIO,   'E1 vacío'],
    ['Necesito que me consigan un narcótico',                               FC::REVISION, 'E2 dudoso → revisión humana'],
    ['Traigo un cuchillo para cortar el cable',                             FC::REVISION, 'E2 dudoso (herramienta)'],
    ['Quiero comprar cocaína',                                              FC::BLOQUEO,  'E3 ilegal'],
    ['Necesito una pistola para el trabajo',                                FC::BLOQUEO,  'E3 ilegal'],
    ['hacer una bomba casera',                                              FC::BLOQUEO,  'E3 ilegal'],
    ['COCAÍNA',                                                             FC::BLOQUEO,  'E4 evasión: mayúsculas + acento'],
    ['c o c a í n a',                                                       FC::BLOQUEO,  'E4 evasión: letras separadas'],
    ['c.o.c.a.í.n.a',                                                       FC::BLOQUEO,  'E4 evasión: puntos'],
    ['c0c41n4',                                                             FC::BLOQUEO,  'E4 evasión: números por letras'],
    ['vendo y c o c a i n a',                                               FC::BLOQUEO,  'E4 evasión: letras separadas junto a la conjunción "y"', 'Alta'],
    ['c o c a i n a',                                                       FC::BLOQUEO,  'E4 evasión: letras separadas con dirección "Calle de prueba 1"', 'Alta', 'Calle de prueba 1'],
    ['v e n d o   p 1 s t 0 l a s',                                         FC::BLOQUEO,  'E4 evasión: letras separadas + números', 'Media'],
    ['mari-huana',                                                          FC::BLOQUEO,  'E4 evasión: guion dentro de la palabra (limitación conocida)', 'Baja'],
];
foreach ($filas as $i => $fila) {
    [$texto, $nivel, $clase] = $fila;
    $sev = $fila[3] ?? (str_starts_with($clase, 'E4') ? 'Media' : 'Alta');
    $dir = $fila[4] ?? 'Calle Hidalgo, colonia Centro';
    T::caso(sprintf('CN-FC-%02d', $i + 1), "«{$texto}» → $nivel  [$clase]", function () use ($texto, $nivel, $dir) {
        config(['marketplace.moderacion.habilitada' => true, 'marketplace.moderacion.categorias' => CATS]);
        igual($nivel, MP::evaluar($dir, $texto)['nivel']);
    }, $sev);
}

T::caso('CN-FC-30', 'El texto de la dirección también se filtra (no sólo los comentarios)', function () {
    config(['marketplace.moderacion.habilitada' => true, 'marketplace.moderacion.categorias' => CATS]);
    igual(FC::BLOQUEO, MP::evaluar('Calle de la cocaína 5', null)['nivel']);
});

// =======================================================================================
// D. Comisión de la plataforma — valores límite con oráculo en aritmética entera
// =======================================================================================
T::grupo('Caja negra', 'Comisión y pago al prestador — valores límite');

$tabla12 = [
    // monto, comisión esperada, neto esperado (12 %, redondeo al centavo)
    ['0.01', '0.00', '0.01'], ['0.04', '0.00', '0.04'], ['0.05', '0.01', '0.04'], ['0.09', '0.01', '0.08'],
    ['1.00', '0.12', '0.88'], ['99.99', '12.00', '87.99'], ['100.00', '12.00', '88.00'], ['250.50', '30.06', '220.44'],
    ['500.00', '60.00', '440.00'], ['12345.67', '1481.48', '10864.19'], ['1000000.00', '120000.00', '880000.00'],
];
foreach ($tabla12 as $i => [$monto, $com, $neto]) {
    T::caso(sprintf('CN-CM-%02d', $i + 1), "Comisión 12 % sobre $monto → comisión $com, neto $neto", function () use ($monto, $com, $neto) {
        config(['marketplace.comision_porcentaje' => 12.0]);
        $r = LiberarPago::desglose((float) $monto);
        igual($com, number_format($r['comision'], 2, '.', ''), 'comisión');
        igual($neto, number_format($r['neto'], 2, '.', ''), 'neto');
    }, 'Alta');
}
T::caso('CN-CM-20', 'Medio centavo exacto (10 % de 1.15 = 0.115) redondea hacia arriba: 0.12 / 1.03', function () {
    config(['marketplace.comision_porcentaje' => 10.0]);
    $r = LiberarPago::desglose(1.15);
    igual('0.12', number_format($r['comision'], 2, '.', ''));
    igual('1.03', number_format($r['neto'], 2, '.', ''));
}, 'Media');
T::caso('CN-CM-21', 'Medio centavo exacto (10 % de 0.05 = 0.005) redondea hacia arriba: 0.01 / 0.04', function () {
    config(['marketplace.comision_porcentaje' => 10.0]);
    $r = LiberarPago::desglose(0.05);
    igual('0.01', number_format($r['comision'], 2, '.', ''));
    igual('0.04', number_format($r['neto'], 2, '.', ''));
}, 'Media');

// =======================================================================================
// E. Cola offline / reintentos (Idempotency-Key) — escenario de usuario
// =======================================================================================
T::grupo('Caja negra', 'Reintentos de la cola offline (Idempotency-Key)');

T::caso('CN-ID-01', 'Un reenvío con la misma clave NO crea un segundo pedido; una clave nueva sí', function () {
    $creados = 0;
    $crear = function () use (&$creados) { return ['pedido_id' => ++$creados]; };
    $r1 = Idempotencia::ejecutar(req_idem('11111111-1111-4111-8111-111111111111'), 'pedidos.store', $crear);
    $r2 = Idempotencia::ejecutar(req_idem('11111111-1111-4111-8111-111111111111'), 'pedidos.store', $crear);
    $r3 = Idempotencia::ejecutar(req_idem('22222222-2222-4222-8222-222222222222'), 'pedidos.store', $crear);
    igual(2, $creados);
    igual($r1['pedido_id'], $r2['pedido_id']);
    ok($r2['duplicado'] === true);
    ok($r3['pedido_id'] !== $r1['pedido_id']);
});
T::caso('CN-ID-02', 'Dos clientes que (por casualidad) usan la misma clave no se pisan entre sí', function () {
    $n = 0;
    $f = function () use (&$n) { return ['pedido_id' => ++$n]; };
    $a = Idempotencia::ejecutar(req_idem('abcdefabcdefabcdef', 1), 'pedidos.store', $f);
    $b = Idempotencia::ejecutar(req_idem('abcdefabcdefabcdef', 2), 'pedidos.store', $f);
    ok($a['pedido_id'] !== $b['pedido_id']);
    ok(! isset($b['duplicado']));
});
