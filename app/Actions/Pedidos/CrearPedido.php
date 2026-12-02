<?php

namespace App\Actions\Pedidos;

use App\Models\Pedido;
use App\Models\Servicio;
use App\Models\User;
use App\Notifications\EstadoPedidoActualizado;
use App\Support\Auditoria;
use App\Support\Moderacion\FiltroContenido;
use App\Support\Moderacion\ModeracionPedidos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El cliente solicita un servicio (mismas reglas que el formulario web).
 * La usa la API; el controlador web conserva su propia copia.
 */
class CrearPedido
{
    /**
     * @param  array{servicio_id: int, direccion_servicio: string, fecha_deseada?: string|null, comentarios?: string|null}  $datos
     */
    public function ejecutar(User $cliente, array $datos): Pedido
    {
        $servicio = Servicio::with('perfilPrestador.user')->findOrFail($datos['servicio_id']);
        $perfil   = $servicio->perfilPrestador;

        // El servicio debe estar publicado y su prestador verificado y sin baneo (RF-08).
        if (! $servicio->activo || $perfil === null || ! $perfil->estaVerificado() || $perfil->user?->estaBaneado()) {
            throw ValidationException::withMessages([
                'servicio_id' => 'Este servicio no está disponible para contratación.',
            ]);
        }

        // Nadie puede contratar su propio servicio.
        if ((int) $perfil->user_id === (int) $cliente->id) {
            throw ValidationException::withMessages([
                'servicio_id' => 'No puedes contratar tu propio servicio.',
            ]);
        }

        // Filtro de seguridad: lo claramente ilegal se rechaza; lo dudoso se retiene para revisión humana.
        $revision = ModeracionPedidos::evaluar($datos['direccion_servicio'], $datos['comentarios'] ?? null);

        if ($revision['nivel'] === FiltroContenido::BLOQUEO) {
            ModeracionPedidos::registrarBloqueo($cliente, $servicio, $revision['categorias']);

            throw ValidationException::withMessages([
                'comentarios' => ModeracionPedidos::MENSAJE_BLOQUEO,
            ]);
        }

        $retenido = $revision['nivel'] === FiltroContenido::REVISION;

        $pedido = DB::transaction(function () use ($datos, $servicio, $cliente, $revision, $retenido) {
            $pedido = Pedido::create([
                'cliente_id'         => $cliente->id,
                'servicio_id'        => $servicio->id,
                'estado'             => Pedido::PENDIENTE,
                'direccion_servicio' => $datos['direccion_servicio'],
                'comentarios'        => $datos['comentarios'] ?? null,
                'fecha_programada'   => $datos['fecha_deseada'] ?? now()->addDays(1),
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

        // Un pedido retenido no avisa al prestador: se le notifica cuando un administrador lo apruebe.
        $prestador = $perfil->user;
        if ($prestador && ! $retenido) {
            $prestador->notify(new EstadoPedidoActualizado($pedido, Pedido::PENDIENTE));
        }

        return $pedido;
    }
}
