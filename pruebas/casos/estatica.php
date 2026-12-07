<?php
/**
 * CAJA BLANCA (análisis estático ejecutable): comprobaciones automáticas sobre el código fuente
 * y los artefactos entregados. Cubren lo que NO se puede ejecutar aquí (controladores, BD, red).
 * Cada caso lee los archivos reales; un fallo señala una inconsistencia comprobable.
 */

function leer(string $rel): string
{
    $ruta = RAIZ.'/'.$rel;
    if (! is_file($ruta)) { throw new Fallo("no existe $rel"); }
    return file_get_contents($ruta);
}

T::grupo('Caja blanca', 'Análisis estático ejecutable (código y artefactos)');

T::caso('EST-01', 'Si las rutas exigen "verified", el modelo User debe implementar MustVerifyEmail (si no, el middleware no bloquea a nadie)', function () {
    $rutas = leer('routes/web.php');
    $user  = leer('app/Models/User.php');
    $usaVerified = substr_count($rutas, "'verified'");
    $implementa  = (bool) preg_match('/class\s+User\s+extends\s+\w+\s+implements\s+[^{]*MustVerifyEmail/s', $user);
    ok(! ($usaVerified > 0 && ! $implementa), "web.php usa 'verified' $usaVerified veces, pero User no implementa MustVerifyEmail");
}, 'Media');

T::caso('EST-02', 'Todas las URL del precaché de public/sw.js existen en public/ (si no, la instalación del Service Worker falla)', function () {
    $sw = leer('public/sw.js');
    preg_match_all('/\\\\?"url\\\\?":\\\\?"(\/[^"\\\\]+)\\\\?"/', $sw, $m);
    $urls = array_unique($m[1]);
    ok(count($urls) > 10, 'no se pudo leer el precaché');
    $faltan = array_values(array_filter($urls, fn ($u) => ! is_file(RAIZ.'/public'.$u)));
    ok($faltan === [], count($faltan).' de '.count($urls).' entradas no existen (p. ej. '.implode(', ', array_slice($faltan, 0, 3)).')');
}, 'Media');

T::caso('EST-03', 'Login API: el correo inexistente no debe costar más tiempo que el existente (sin Hash::make por petición)', function () {
    $src = leer('app/Http/Controllers/Api/AuthApiController.php');
    ok(! preg_match('/\?\?\s*Hash::make\(/', $src), 'Hash::make(...) se ejecuta sólo cuando el correo no existe: medido ≈2.0× más lento (≈400 ms vs ≈200 ms con bcrypt coste 12)');
}, 'Media');

T::caso('EST-04', 'Login API: el límite de intentos no debe depender de la IP si el comentario promete frenar la fuerza bruta "aunque se cambie de IP"', function () {
    $src = leer('app/Http/Controllers/Api/AuthApiController.php');
    $prometeSinIp = str_contains($src, 'aunque se cambie de dirección IP');
    $llaveUsaIp   = (bool) preg_match('/\$llave\s*=\s*[^;]*\$request->ip\(\)/', $src);
    ok(! ($prometeSinIp && $llaveUsaIp), 'la llave del limitador incluye la IP: rotar de IP reinicia el contador por correo (el comentario afirma lo contrario)');
}, 'Media');

T::caso('EST-05', 'RetenerPago: el cobro y el cambio de estado del pedido deben ser atómicos (misma transacción)', function () {
    $src = leer('app/Actions/Pagos/RetenerPago.php');
    $posCierre = strpos($src, 'return $pago;');
    $posEstado = strpos($src, 'cambiarEstado->ejecutar');
    ok($posCierre !== false && $posEstado !== false, 'estructura inesperada');
    ok($posEstado < $posCierre, 'el estado "pagado" se aplica DESPUÉS de confirmar el pago; si falla sólo se registra un warning y el pedido queda en "aceptado" con dinero retenido');
}, 'Media');

T::caso('EST-05b', 'ConfirmarPagoMercadoPago: un reintento del webhook debe poder completar el paso "pedido → pagado" que falló la primera vez', function () {
    $src = leer('app/Actions/Pagos/ConfirmarPagoMercadoPago.php');
    $soloPrimeraVez = (bool) preg_match("/\\\$resultado === 'aprobado' && config\('marketplace.escrow_habilitado'\)/", $src)
        && str_contains($src, "\$resultado = 'ya_confirmado'");
    ok(! $soloPrimeraVez, "el cambio de estado sólo corre cuando resultado='aprobado' (primera vez); el reintento devuelve 'ya_confirmado' y no repara un pedido que quedó en 'aceptado'");
}, 'Media');

T::caso('EST-06', 'La regla "solicitar pedido" debe vivir en un solo lugar (el controlador web duplica CrearPedido)', function () {
    $web = leer('app/Http/Controllers/PedidoController.php');
    ok(str_contains($web, 'CrearPedido'), 'PedidoController::store reimplementa las validaciones (incluida la comparación estricta $perfil->user_id === Auth::id(), distinta de la (int) de CrearPedido)');
}, 'Baja');

T::caso('EST-07', '.env.example documenta MP_WEBHOOK_SECRET (sin él el webhook acepta notificaciones sin verificar la firma)', function () {
    $env = leer('.env.example');
    ok(str_contains($env, 'MP_WEBHOOK_SECRET'), '.env.example no menciona MP_WEBHOOK_SECRET ni MP_ACCESS_TOKEN');
}, 'Baja');

T::caso('EST-08', 'Sintaxis: todos los archivos PHP del proyecto compilan sin errores (php -l)', function () {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RAIZ, FilesystemIterator::SKIP_DOTS));
    $n = 0; $mal = [];
    foreach ($it as $f) {
        $p = $f->getPathname();
        if (! str_ends_with($p, '.php') || str_contains($p, '/pruebas/')) { continue; }
        $n++;
        exec('php -l '.escapeshellarg($p).' 2>&1', $out, $rc);
        if ($rc !== 0) { $mal[] = $p; }
    }
    ok($mal === [], 'con errores: '.implode(', ', $mal));
    ok($n > 100, "sólo se revisaron $n archivos");
});
