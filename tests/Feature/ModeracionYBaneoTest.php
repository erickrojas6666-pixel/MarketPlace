<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreaEscenarios;
use Tests\Concerns\PreparaBaseDeDatos;
use Tests\TestCase;

/**
 * Baneo de cuentas, filtro de solicitudes peligrosas, comentarios del pedido y pestaña Pedidos.
 */
#[Group('db'), Group('moderacion')]
class ModeracionYBaneoTest extends TestCase
{
    use CreaEscenarios, PreparaBaseDeDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarMarketplace();
    }

    private function admin(string $rol = 'admin'): User
    {
        return $this->crearUsuario($rol, ['nombre' => 'Admin Prueba']);
    }

    /* ---------------------------- comentarios ---------------------------- */

    public function test_el_comentario_del_cliente_se_guarda_y_lo_ve_el_prestador(): void
    {
        $e = $this->escenario();

        $id = (int) $this->dato(
            $this->solicitarPedidoApi($e, null, ['comentarios' => 'Casa azul, portón negro. Hay un perro.'])->assertCreated(),
            'id'
        );

        $this->assertSame('Casa azul, portón negro. Hay un perro.', Pedido::findOrFail($id)->comentarios);

        $vistoPorPrestador = $this->api($e->prestador)->getJson("/api/pedidos/{$id}")->assertOk();
        $this->assertSame('Casa azul, portón negro. Hay un perro.', $this->dato($vistoPorPrestador, 'comentarios'));
    }

    public function test_el_comentario_no_puede_pasar_de_mil_caracteres(): void
    {
        $e = $this->escenario();

        $this->solicitarPedidoApi($e, null, ['comentarios' => str_repeat('a', 1001)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('comentarios');
    }

    /* ---------------------------- filtro de pedidos ---------------------------- */

    public function test_una_solicitud_claramente_ilegal_se_rechaza_y_queda_registrada(): void
    {
        $e = $this->escenario();

        $this->solicitarPedidoApi($e, null, ['comentarios' => 'Necesito venta de cocaína para mañana'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('comentarios');

        $this->assertSame(0, Pedido::count());
        $this->assertDatabaseHas('log_auditoria', [
            'accion'     => 'pedido.bloqueado_filtro',
            'entidad_id' => $e->cliente->id,
        ]);
        $this->assertSame(0, $e->prestador->notifications()->count());
    }

    public function test_una_solicitud_dudosa_queda_retenida_y_el_prestador_no_la_ve(): void
    {
        $e = $this->escenario();

        $crear = $this->solicitarPedidoApi($e, null, ['comentarios' => 'Mejor pagar por fuera de la app'])->assertCreated();
        $id    = (int) $this->dato($crear, 'id');

        $this->assertTrue($this->dato($crear, 'en_revision'));
        $this->assertSame(Pedido::MOD_EN_REVISION, Pedido::findOrFail($id)->moderacion_estado);

        // El prestador no recibe aviso, no lo lista, no abre su detalle y no puede cambiarlo.
        $this->assertSame(0, $e->prestador->notifications()->count());

        $ids = collect($this->api($e->prestador)->getJson('/api/pedidos')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertNotContains($id, $ids);

        $this->api($e->prestador)->getJson("/api/pedidos/{$id}")->assertNotFound();
        $this->cambiarEstadoApi($e->prestador, $id, 'aceptado')->assertNotFound();

        // El cliente sí lo ve.
        $this->api($e->cliente)->getJson("/api/pedidos/{$id}")->assertOk();
    }

    public function test_el_prestador_no_puede_chatear_en_un_pedido_retenido(): void
    {
        $e  = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e, null, ['comentarios' => 'pagar por fuera'])->assertCreated(), 'id');

        $this->sinSesion()->actingAs($e->prestador)->getJson(route('mensajes.index', $id))->assertNotFound();
    }

    /* ---------------------------- panel de moderación ---------------------------- */

    public function test_el_admin_aprueba_y_entonces_el_prestador_lo_ve_y_se_le_avisa(): void
    {
        $e  = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e, null, ['comentarios' => 'pagar por fuera'])->assertCreated(), 'id');

        $this->sinSesion()->actingAs($this->admin())
            ->post(route('admin.moderacion.aprobar', $id))
            ->assertSessionHas('success');

        $pedido = Pedido::findOrFail($id);
        $this->assertSame(Pedido::MOD_APROBADO, $pedido->moderacion_estado);
        $this->assertSame(1, $e->prestador->notifications()->count());

        $ids = collect($this->api($e->prestador)->getJson('/api/pedidos')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($id, $ids);
    }

    public function test_el_admin_rechaza_y_banea_al_cliente_en_un_solo_paso(): void
    {
        $e  = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e, null, ['comentarios' => 'pagar por fuera'])->assertCreated(), 'id');

        $this->sinSesion()->actingAs($this->admin())
            ->post(route('admin.moderacion.rechazar', $id), [
                'banear'       => true,
                'motivo_baneo' => 'Intentó contratar algo ilegal.',
            ])
            ->assertSessionHas('success');

        $pedido = Pedido::findOrFail($id);
        $this->assertSame(Pedido::CANCELADO, $pedido->estado);
        $this->assertSame(Pedido::MOD_RECHAZADO, $pedido->moderacion_estado);
        $this->assertSame(0, $e->prestador->notifications()->count());
        $this->assertTrue($e->cliente->fresh()->estaBaneado());
    }

    public function test_un_pedido_ya_revisado_no_se_puede_aprobar_otra_vez(): void
    {
        $e  = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e, null, ['comentarios' => 'pagar por fuera'])->assertCreated(), 'id');
        $admin = $this->admin();

        $this->sinSesion()->actingAs($admin)->post(route('admin.moderacion.aprobar', $id));
        $this->post(route('admin.moderacion.aprobar', $id))->assertSessionHas('error');

        $this->assertSame(1, $e->prestador->notifications()->count());
    }

    public function test_solo_un_admin_entra_al_panel_de_moderacion(): void
    {
        $e = $this->escenario();

        $this->sinSesion()->actingAs($e->cliente)->get(route('admin.moderacion.index'))->assertForbidden();
        $this->sinSesion()->actingAs($this->admin())->get(route('admin.moderacion.index'))->assertOk();
    }

    /* ---------------------------- baneo ---------------------------- */

    public function test_una_cuenta_baneada_no_puede_iniciar_sesion_por_la_web_ni_por_la_api(): void
    {
        $e = $this->escenario();

        $this->sinSesion()->actingAs($this->admin());
        $this->post(route('admin.usuarios.banear', $e->cliente), ['motivo' => 'Contenido ilegal reiterado'])
            ->assertSessionHas('success');

        $this->assertTrue($e->cliente->fresh()->estaBaneado());

        $this->sinSesion()->postJson('/api/auth/login', ['email' => $e->cliente->email, 'password' => 'Password123!'])
            ->assertForbidden();

        $this->sinSesion()->post('/login', ['email' => $e->cliente->email, 'password' => 'Password123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_banear_cierra_la_sesion_y_revoca_los_tokens(): void
    {
        $e = $this->escenario();

        $token = $this->postJson('/api/auth/login', ['email' => $e->cliente->email, 'password' => 'Password123!'])
            ->assertOk()->json('token');

        $this->sinSesion()->actingAs($this->admin());
        $this->post(route('admin.usuarios.banear', $e->cliente), ['motivo' => 'Contenido ilegal reiterado']);

        $this->sinSesion()->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();

        // Aunque tuviera sesión web abierta, la siguiente petición la cierra.
        $this->sinSesion()->actingAs($e->cliente->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_los_servicios_de_un_prestador_baneado_salen_del_catalogo_y_no_se_pueden_contratar(): void
    {
        $e = $this->escenario();

        $this->getJson('/api/servicios')->assertOk();
        $this->assertCount(1, $this->getJson('/api/servicios')->json('data'));

        $e->prestador->forceFill(['baneado_en' => now(), 'motivo_baneo' => 'Prueba de baneo'])->save();

        $this->assertCount(0, $this->getJson('/api/servicios')->json('data'));

        $this->solicitarPedidoApi($e)->assertStatus(422)->assertJsonValidationErrors('servicio_id');
    }

    public function test_reactivar_devuelve_el_acceso(): void
    {
        $e = $this->escenario();
        $e->cliente->forceFill(['baneado_en' => now(), 'motivo_baneo' => 'Prueba de baneo'])->save();

        $this->sinSesion()->actingAs($this->admin());
        $this->delete(route('admin.usuarios.reactivar', $e->cliente))->assertSessionHas('success');

        $this->assertFalse($e->cliente->fresh()->estaBaneado());
        $this->sinSesion()->postJson('/api/auth/login', ['email' => $e->cliente->email, 'password' => 'Password123!'])->assertOk();
    }

    public function test_reglas_de_seguridad_del_baneo(): void
    {
        $admin      = $this->admin();
        $otroAdmin  = $this->admin();
        $super      = $this->admin('superadmin');

        $this->sinSesion()->actingAs($admin);

        // Nadie se banea a sí mismo.
        $this->post(route('admin.usuarios.banear', $admin), ['motivo' => 'Me baneo a mí mismo'])->assertSessionHas('error');
        // Un admin no puede banear a otro admin ni a un superadmin.
        $this->post(route('admin.usuarios.banear', $otroAdmin), ['motivo' => 'Quiero quitarlo del medio'])->assertSessionHas('error');
        $this->post(route('admin.usuarios.banear', $super), ['motivo' => 'Quiero quitarlo del medio'])->assertSessionHas('error');
        // El motivo es obligatorio.
        $this->post(route('admin.usuarios.banear', $this->crearUsuario('cliente')), ['motivo' => 'corto'])->assertSessionHasErrors('motivo');

        $this->assertFalse($otroAdmin->fresh()->estaBaneado());
        $this->assertFalse($super->fresh()->estaBaneado());
    }

    /* ---------------------------- pestaña Pedidos ---------------------------- */

    public function test_la_pestana_pedidos_trae_acciones_segun_quien_mira(): void
    {
        $e  = $this->escenario();
        $id = (int) $this->dato($this->solicitarPedidoApi($e)->assertCreated(), 'id');

        $delPrestador = $this->sinSesion()->actingAs($e->prestador)->get(route('pedidos.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertTrue($delPrestador['esPrestador']);
        $this->assertSame($id, $delPrestador['pedidos'][0]['id']);
        $this->assertEqualsCanonicalizing(['aceptado', 'rechazado'], $delPrestador['pedidos'][0]['acciones']);

        $delCliente = $this->sinSesion()->actingAs($e->cliente)->get(route('pedidos.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertFalse($delCliente['esPrestador']);
        $this->assertSame(['cancelado'], $delCliente['pedidos'][0]['acciones']);
    }

    public function test_el_enlace_viejo_del_chat_redirige_a_pedidos(): void
    {
        $e = $this->escenario();

        $this->actingAs($e->cliente)->get('/dashboard?chat=7')->assertRedirect(route('pedidos.index', ['chat' => 7]));
    }

    public function test_el_dashboard_del_cliente_trae_el_catalogo_para_contratar(): void
    {
        $e = $this->escenario();

        $props = $this->actingAs($e->cliente)->get(route('dashboard'))->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['todosLosServicios']);
        $this->assertSame(0, $props['resumenPedidos']['porAtender']);
    }
}
