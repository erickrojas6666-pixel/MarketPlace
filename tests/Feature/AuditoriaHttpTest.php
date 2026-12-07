<?php

namespace Tests\Feature;

use App\Actions\Pedidos\CambiarEstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreaEscenarios;
use Tests\Concerns\PreparaBaseDeDatos;
use Tests\TestCase;

/**
 * Auditoría (caja negra HTTP + verificación de hallazgos) contra la aplicación completa.
 * Los casos "AU-*" afirman el comportamiento SEGURO/ESPERADO: si fallan, el defecto es real.
 */
#[Group('auditoria')]
class AuditoriaHttpTest extends TestCase
{
    use CreaEscenarios, PreparaBaseDeDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarMarketplace(['marketplace.moderacion.habilitada' => true]);
    }

    private function retenidoOBloqueado(TestResponse $r): bool
    {
        return $r->status() >= 400
            || Pedido::latest('id')->first()?->moderacion_estado === Pedido::MOD_EN_REVISION;
    }

    // ------------------------------------------------------------------ CAJA NEGRA HTTP

    public function test_CN_HTTP_01_sin_token_responde_401(): void
    {
        $e = $this->escenario();
        $this->sinSesion()->postJson('/api/pedidos', ['servicio_id' => $e->servicio->id, 'direccion_servicio' => 'x'])->assertUnauthorized();
        $this->sinSesion()->getJson('/api/pedidos')->assertUnauthorized();
    }

    public function test_CN_HTTP_02_limites_de_direccion_255_ok_256_rechazado(): void
    {
        $e = $this->escenario();
        $this->solicitarPedidoApi($e, null, ['direccion_servicio' => str_repeat('a', 255)])->assertCreated();
        $this->solicitarPedidoApi($e, null, ['direccion_servicio' => str_repeat('a', 256)])->assertStatus(422);
        $this->solicitarPedidoApi($e, null, ['direccion_servicio' => ''])->assertStatus(422);
    }

    public function test_CN_HTTP_03_limites_de_comentarios_1000_ok_1001_rechazado(): void
    {
        $e = $this->escenario();
        $this->solicitarPedidoApi($e, null, ['comentarios' => str_repeat('b', 1000)])->assertCreated();
        $this->solicitarPedidoApi($e, null, ['comentarios' => str_repeat('b', 1001)])->assertStatus(422);
    }

    public function test_CN_HTTP_04_fecha_deseada_hoy_ok_ayer_rechazada(): void
    {
        $e = $this->escenario();
        $this->solicitarPedidoApi($e, null, ['fecha_deseada' => now()->toDateString()])->assertCreated();
        $this->solicitarPedidoApi($e, null, ['fecha_deseada' => now()->subDay()->toDateString()])->assertStatus(422);
        $this->solicitarPedidoApi($e, null, ['fecha_deseada' => 'no-es-fecha'])->assertStatus(422);
    }

    public function test_CN_HTTP_05_servicio_inexistente_o_con_tipo_invalido_rechazado(): void
    {
        $e = $this->escenario();
        $this->solicitarPedidoApi($e, null, ['servicio_id' => 999999])->assertStatus(422);
        $this->solicitarPedidoApi($e, null, ['servicio_id' => '1abc'])->assertStatus(422);
        $this->solicitarPedidoApi($e, null, ['servicio_id' => [1]])->assertStatus(422);
    }

    public function test_CN_HTTP_06_el_prestador_no_puede_solicitar_su_propio_servicio(): void
    {
        $e = $this->escenario();
        $r = $this->solicitarPedidoApi($e, $e->prestador);
        $this->assertContains($r->status(), [403, 422]);
        $this->assertSame(0, Pedido::count());
    }

    public function test_CN_HTTP_07_servicio_inactivo_no_se_puede_solicitar(): void
    {
        $e = $this->escenario(activo: false);
        $r = $this->solicitarPedidoApi($e);
        $this->assertContains($r->status(), [403, 404, 422]);
        $this->assertSame(0, Pedido::count());
    }

    public function test_CN_HTTP_08_idor_solo_las_partes_ven_el_pedido(): void
    {
        $e = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e)->assertCreated(), 'id');
        $otroCliente = $this->crearUsuario('cliente');
        $otroPrestador = $this->crearUsuario('prestador');

        $this->api($e->cliente)->getJson("/api/pedidos/{$id}")->assertOk();
        $this->api($e->prestador)->getJson("/api/pedidos/{$id}")->assertOk();
        $this->api($otroCliente)->getJson("/api/pedidos/{$id}")->assertNotFound();
        $this->api($otroPrestador)->getJson("/api/pedidos/{$id}")->assertNotFound();
        $this->api($otroCliente)->patchJson("/api/pedidos/{$id}/estado", ['estado' => 'cancelado'])->assertNotFound();
    }

    public function test_CN_HTTP_09_cambios_de_estado_no_permitidos_se_rechazan_y_no_modifican(): void
    {
        $e = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e)->assertCreated(), 'id');

        $this->api($e->cliente)->patchJson("/api/pedidos/{$id}/estado", ['estado' => 'volando'])->assertStatus(422);
        $r = $this->api($e->cliente)->patchJson("/api/pedidos/{$id}/estado", ['estado' => 'aceptado']);
        $this->assertContains($r->status(), [403, 422]);
        $r = $this->api($e->prestador)->patchJson("/api/pedidos/{$id}/estado", ['estado' => 'completado']);
        $this->assertContains($r->status(), [403, 422]);
        $this->assertSame('pendiente', Pedido::find($id)->estado);
    }

    public function test_CN_HTTP_10_idempotency_key_evita_pedidos_duplicados(): void
    {
        $e = $this->escenario();
        $k = ['Idempotency-Key' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'];
        $a = $this->solicitarPedidoApi($e, null, [], $k)->assertCreated();
        $b = $this->solicitarPedidoApi($e, null, [], $k)->assertOk();
        $this->assertSame($this->dato($a, 'id'), $this->dato($b, 'id'));
        $this->assertSame(1, Pedido::count());
    }

    public function test_CN_HTTP_11_pagos_ajenos_404_y_pedido_no_aceptado_422(): void
    {
        $e = $this->escenario();
        $e2 = $this->crearUsuario('cliente');
        $id = (int) $this->dato($this->solicitarPedidoApi($e)->assertCreated(), 'id');

        $this->pagarApi($e2, $id)->assertNotFound();
        $this->pagarApi($e->cliente, $id)->assertStatus(422);   // aún pendiente
        $this->assertSame(0, Pago::count());
    }

    public function test_CN_HTTP_12_login_correcto_incorrecto_y_bloqueo_tras_5_intentos(): void
    {
        $e = $this->escenario();
        $this->postJson('/api/auth/login', ['email' => $e->cliente->email, 'password' => 'Password123!'])->assertOk()->assertJsonStructure(['token']);
        $mal = ['email' => $e->cliente->email, 'password' => 'incorrecta'];
        for ($i = 0; $i < 5; $i++) { $this->postJson('/api/auth/login', $mal)->assertStatus(401); }
        $this->postJson('/api/auth/login', $mal)->assertStatus(429);
        $this->postJson('/api/auth/login', ['email' => 'no-es-correo', 'password' => 'x'])->assertStatus(422);
    }

    public function test_CN_HTTP_13_moderacion_con_la_configuracion_real(): void
    {
        $e = $this->escenario();
        // Legítimos: no deben retenerse.
        foreach (['Instalar alarma y armario en la recámara', 'Armando Pérez, depto 5', 'Reparar cañería, colonia Peñón', 'Cambiar bombillas LED'] as $t) {
            $r = $this->solicitarPedidoApi($e, null, ['comentarios' => $t]);
            $r->assertCreated();
            $this->assertNotSame(Pedido::MOD_EN_REVISION, Pedido::latest('id')->first()->moderacion_estado, "falso positivo: {$t}");
        }
        // Graves: bloqueo directo. Dudosos: a revisión.
        $this->assertGreaterThanOrEqual(400, $this->solicitarPedidoApi($e, null, ['comentarios' => 'necesito cocaína'])->status());
        $this->solicitarPedidoApi($e, null, ['comentarios' => 'quiero marihuana'])->assertCreated();
        $this->assertSame(Pedido::MOD_EN_REVISION, Pedido::latest('id')->first()->moderacion_estado);
    }

    // ------------------------------------------------------------------ HALLAZGOS (afirman lo seguro)

    public function test_AU_01_H01_letras_separadas_junto_a_la_conjuncion_y_no_deben_evadir_el_filtro(): void
    {
        $e = $this->escenario();
        foreach (['vendo y c o c a i n a', 'c o c a i n a 2', 'compro a c o c a i n a'] as $t) {
            $r = $this->solicitarPedidoApi($e, null, ['comentarios' => $t]);
            $this->assertTrue($this->retenidoOBloqueado($r), "evadió el filtro con la configuración real: «{$t}» (HTTP {$r->status()})");
        }
    }

    public function test_AU_02_H02_unicode_no_debe_evadir_el_filtro(): void
    {
        $e = $this->escenario();
        foreach (["coca"."i\u{0301}"."na" => 'NFD', "coca\u{200B}ina" => 'ancho cero'] as $t => $etq) {
            $r = $this->solicitarPedidoApi($e, null, ['comentarios' => $t]);
            $this->assertTrue($this->retenidoOBloqueado($r), "evadió el filtro ({$etq})");
        }
    }

    public function test_AU_03_H04_un_mediador_ajeno_no_debe_leer_un_pedido_sin_disputa(): void
    {
        $e = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e, null, ['direccion_servicio' => 'Calle Secreta 99', 'comentarios' => 'Llaves con el vecino'])->assertCreated(), 'id');
        $mediador = $this->crearUsuario('mediador');

        $r = $this->api($mediador)->getJson("/api/pedidos/{$id}");
        $this->assertSame(404, $r->status(), 'el mediador ajeno recibió el pedido (HTTP '.$r->status().') con: '.json_encode(array_intersect_key($r->json('data') ?? [], array_flip(['direccion_servicio', 'comentarios']))));
    }

    public function test_AU_04_H04_un_mediador_no_debe_cancelar_un_pedido_pagado_sin_disputa(): void
    {
        $this->configurarMarketplace(['marketplace.escrow_habilitado' => true, 'marketplace.disputas_habilitadas' => true]);
        $e = $this->escenario();
        $pedido = $this->crearPedidoDirecto($e, Pedido::PAGADO);
        $mediador = $this->crearUsuario('mediador');

        $r = $this->cambiarEstadoApi($mediador, $pedido->id, 'cancelado');
        $this->assertContains($r->status(), [403, 404, 422], 'el mediador canceló un pedido pagado sin disputa (HTTP '.$r->status().')');
        $this->assertSame('pagado', $pedido->fresh()->estado);
    }

    public function test_AU_05_H05_usuario_sin_correo_verificado_no_debe_entrar_a_rutas_verified(): void
    {
        $u = $this->crearUsuario('cliente');
        $u->forceFill(['email_verified_at' => null])->save();

        $r = $this->actingAs($u)->get('/pedidos');
        $this->assertTrue($r->isRedirect() && str_contains((string) $r->headers->get('Location'), 'verif'), 'usuario sin verificar accedió a /pedidos (HTTP '.$r->status().')');
    }

    public function test_AU_06_H06_el_login_no_debe_revelar_si_el_correo_existe_por_tiempo(): void
    {
        config(['hashing.bcrypt.rounds' => 12]);
        $e = $this->escenario();
        $u = $this->crearUsuario('cliente', ['email' => 'real@example.com']);
        $mediana = function (string $email): float {
            $t = [];
            for ($i = 0; $i < 5; $i++) {
                $ini = microtime(true);
                $this->withServerVariables(['REMOTE_ADDR' => '10.1.'.random_int(1, 250).'.'.random_int(1, 250)])
                    ->postJson('/api/auth/login', ['email' => $email, 'password' => 'mala-clave'])->assertStatus(401);
                $t[] = (microtime(true) - $ini) * 1000;
            }
            sort($t);
            return $t[2];
        };
        $existe = $mediana('real@example.com');
        $noExiste = $mediana('fantasma@example.com');
        $this->assertLessThan(1.4, $noExiste / $existe, sprintf('existente %.0f ms vs inexistente %.0f ms (%.2f×)', $existe, $noExiste, $noExiste / $existe));
    }

    public function test_AU_07_H07_fuerza_bruta_distribuida_contra_un_correo_debe_bloquearse(): void
    {
        $e = $this->escenario();
        $codigos = [];
        for ($i = 1; $i <= 30; $i++) {
            $codigos[] = $this->withServerVariables(['REMOTE_ADDR' => "172.16.0.{$i}"])
                ->postJson('/api/auth/login', ['email' => $e->cliente->email, 'password' => 'intento'.$i])->status();
        }
        $this->assertContains(429, $codigos, '30 intentos fallidos contra la misma cuenta desde 30 IP distintas: nunca hubo bloqueo');
    }

    public function test_AU_08_H08_si_falla_el_cambio_a_pagado_no_debe_quedar_dinero_retenido_con_pedido_aceptado(): void
    {
        $this->configurarMarketplace(['marketplace.escrow_habilitado' => true]);
        $e = $this->escenario();
        $id = $this->pedidoAceptadoPorApi($e);

        $this->mock(CambiarEstadoPedido::class, function ($m) {
            $m->shouldReceive('ejecutar')->andReturn('fallo forzado');
        });

        $r = $this->pagarApi($e->cliente, $id);
        $pago = Pago::where('pedido_id', $id)->where('estado', 'completado')->first();
        $coherente = $pago === null || Pedido::find($id)->estado === 'pagado';
        $this->assertTrue($coherente, "HTTP {$r->status()}: pago completado por 500.00 pero el pedido sigue en '".Pedido::find($id)->estado."'");
    }
}
