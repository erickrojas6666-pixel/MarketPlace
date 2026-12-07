<?php
/**
 * Uso:  XDEBUG_MODE=coverage php pruebas/ejecutar.php
 * Genera pruebas/resultados/resultados.json y pruebas/resultados/cobertura.json
 */

require __DIR__.'/bootstrap.php';
require __DIR__.'/runner.php';
require __DIR__.'/casos/blanca.php';
require __DIR__.'/casos/negra.php';
require __DIR__.'/casos/estatica.php';

// ---------------------------------------------------------------- cobertura
$objetivos = [
    'app/Support/Pedidos/TransicionesPedido.php',
    'app/Actions/Pedidos/CambiarEstadoPedido.php',
    'app/Policies/PedidoPolicy.php',
    'app/Support/Chat/AccesoChat.php',
    'app/Support/Idempotencia.php',
    'app/Actions/Pagos/LiberarPago.php',
    'app/Services/MercadoPagoService.php',
    'app/Support/Moderacion/FiltroContenido.php',
    'app/Support/Moderacion/ModeracionPedidos.php',
];

$cobertura = [];
if ($GLOBALS['__cobertura']) {
    $datos = xdebug_get_code_coverage();
    xdebug_stop_code_coverage(false);

    foreach ($objetivos as $rel) {
        $ruta = RAIZ.'/'.$rel;
        $d = $datos[$ruta] ?? null;
        if ($d === null) { continue; }

        $lineas = $d['lines'] ?? $d;
        $ejecutables = 0; $cubiertas = 0;
        foreach ($lineas as $n => $hit) {
            if ($hit === -2) { continue; }          // -2: la línea no contiene código ejecutable
            $ejecutables++;                          // 1 = ejecutada, -1 = no ejecutada
            if ($hit >= 1) { $cubiertas++; }
        }

        $ramas = 0; $ramasHit = 0; $caminos = 0; $caminosHit = 0;
        $sinCubrir = [];
        foreach ($d['functions'] ?? [] as $fn => $info) {
            if ($fn === '{main}') { continue; }
            foreach ($info['branches'] ?? [] as $b) {
                $ramas++;
                if (! empty($b['hit'])) { $ramasHit++; } else { $sinCubrir[] = $fn.' L'.$b['line_start']; }
            }
            foreach ($info['paths'] ?? [] as $p) {
                $caminos++;
                if (! empty($p['hit'])) { $caminosHit++; }
            }
        }

        $cobertura[$rel] = [
            'lineas'        => [$cubiertas, $ejecutables],
            'ramas'         => [$ramasHit, $ramas],
            'caminos'       => [$caminosHit, $caminos],
            'ramas_sin_cubrir' => array_slice($sinCubrir, 0, 12),
        ];
    }
}

// ---------------------------------------------------------------- resumen
@mkdir(__DIR__.'/resultados', 0777, true);
file_put_contents(__DIR__.'/resultados/resultados.json', json_encode(T::$resultados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
file_put_contents(__DIR__.'/resultados/cobertura.json', json_encode($cobertura, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$porTipo = [];
foreach (T::$resultados as $r) {
    $porTipo[$r['tipo']]['total'] = ($porTipo[$r['tipo']]['total'] ?? 0) + 1;
    $porTipo[$r['tipo']][$r['ok'] ? 'ok' : 'fallo'] = ($porTipo[$r['tipo']][$r['ok'] ? 'ok' : 'fallo'] ?? 0) + 1;
}

echo "\n=== RESULTADOS ===\n";
foreach ($porTipo as $tipo => $c) {
    printf("%-12s total=%d  pasan=%d  fallan=%d\n", $tipo, $c['total'], $c['ok'] ?? 0, $c['fallo'] ?? 0);
}
$g = '';
foreach (T::$resultados as $r) {
    if ($g !== $r['tipo'].' · '.$r['grupo']) { $g = $r['tipo'].' · '.$r['grupo']; echo "\n## $g\n"; }
    printf("  [%s] %-10s %s%s\n", $r['ok'] ? ' OK ' : 'FAIL', $r['id'], mb_strimwidth($r['desc'], 0, 110, '…'), $r['ok'] ? '' : "\n         → ({$r['sev']}) ".mb_strimwidth($r['msg'], 0, 230, '…'));
}
if ($cobertura) {
    echo "\n=== COBERTURA (código real de app/) ===\n";
    foreach ($cobertura as $rel => $c) {
        $pc = fn (array $x) => $x[1] ? sprintf('%5.1f%% (%d/%d)', 100 * $x[0] / $x[1], $x[0], $x[1]) : '  n/a';
        printf("%-52s líneas %s  ramas %s  caminos %s\n", $rel, $pc($c['lineas']), $pc($c['ramas']), $pc($c['caminos']));
    }
}
