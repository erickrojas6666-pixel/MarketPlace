<?php

namespace App\Support\Pedidos;

use App\Models\Pedido;
use App\Models\PerfilPrestador;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cuántos pedidos esperan una acción de la persona (para el aviso numérico de la pestaña "Pedidos"
 * y el resumen del inicio). Las dos pantallas usan estas mismas reglas.
 */
final class ResumenPedidos
{
    /**
     * Estados en los que el prestador tiene algo que hacer. Sin escrow inicia el trabajo apenas acepta;
     * con escrow espera el pago (que marca el sistema), así que "aceptado" ya no depende de él.
     *
     * @return list<string>
     */
    public static function estadosPorAtenderPrestador(): array
    {
        return config('marketplace.escrow_habilitado')
            ? [Pedido::PENDIENTE, Pedido::PAGADO]
            : [Pedido::PENDIENTE, Pedido::ACEPTADO, Pedido::PAGADO];
    }

    /**
     * Estados en los que le toca al cliente: pagar o confirmar el trabajo.
     *
     * @return list<string>
     */
    public static function estadosPorAtenderCliente(): array
    {
        return [Pedido::ACEPTADO, Pedido::COMPLETADO];
    }

    /** Pedidos recibidos por el prestador (sin los retenidos por moderación). */
    public static function consultaDelPrestador(int $perfilId): Builder
    {
        return Pedido::query()
            ->visibleParaPrestador()
            ->whereHas('servicio', fn ($q) => $q->where('perfil_prestador_id', $perfilId));
    }

    /** Cantidad de pedidos que esperan acción de este usuario (0 si no aplica a su rol). */
    public static function porAtender(User $user): int
    {
        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return 0;
        }

        if ($user->hasRole('prestador')) {
            $perfilId = PerfilPrestador::where('user_id', $user->id)->value('id');

            return $perfilId === null
                ? 0
                : self::consultaDelPrestador((int) $perfilId)
                    ->whereIn('estado', self::estadosPorAtenderPrestador())
                    ->count();
        }

        return Pedido::where('cliente_id', $user->id)
            ->whereIn('estado', self::estadosPorAtenderCliente())
            ->count();
    }
}
