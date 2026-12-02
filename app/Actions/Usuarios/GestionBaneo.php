<?php

namespace App\Actions\Usuarios;

use App\Models\User;
use App\Support\Auditoria;
use Illuminate\Support\Facades\DB;

/**
 * Banear y reactivar cuentas. Es el único punto por el que cambia el estado de baneo,
 * así el panel de usuarios y el de moderación aplican exactamente las mismas reglas.
 *
 * Reglas de seguridad:
 *  - Nadie puede banearse a sí mismo.
 *  - Solo un superadministrador puede banear a un administrador o a otro superadministrador.
 *  - Siempre debe quedar al menos un administrador activo (sin baneo).
 *  - Al banear se cierran las sesiones web y se revocan los tokens de la API.
 */
class GestionBaneo
{
    private const ROLES_ADMIN = ['admin', 'superadmin'];

    public const MIN_MOTIVO = 10;

    /** @return string|null mensaje de error, o null si la cuenta quedó baneada */
    public function banear(User $actor, User $objetivo, string $motivo): ?string
    {
        $motivo = trim($motivo);

        if ($objetivo->id === $actor->id) {
            return 'No puedes banear tu propia cuenta.';
        }

        if ($objetivo->estaBaneado()) {
            return 'Esta cuenta ya está baneada.';
        }

        if ($objetivo->hasAnyRole(self::ROLES_ADMIN)) {
            if (! $actor->hasRole('superadmin')) {
                return 'Solo un superadministrador puede banear a un administrador.';
            }

            if (! $this->existeOtroAdministradorActivo($objetivo)) {
                return 'Debe quedar al menos un administrador activo en el sistema.';
            }
        }

        if (mb_strlen($motivo) < self::MIN_MOTIVO) {
            return 'Escribe el motivo del baneo (mínimo '.self::MIN_MOTIVO.' caracteres).';
        }

        DB::transaction(function () use ($actor, $objetivo, $motivo) {
            $objetivo->forceFill([
                'baneado_en'     => now(),
                'motivo_baneo'   => mb_substr($motivo, 0, 500),
                'baneado_por'    => $actor->id,
                'remember_token' => null, // invalida "recordarme"
            ])->save();

            Auditoria::registrar('usuario.baneado', 'user', $objetivo->id, null, [
                'roles'  => $objetivo->getRoleNames()->all(),
                'motivo' => mb_substr($motivo, 0, 500),
            ]);
        });

        $this->cerrarAccesosDe($objetivo);

        return null;
    }

    /** @return string|null mensaje de error, o null si la cuenta quedó reactivada */
    public function reactivar(User $actor, User $objetivo): ?string
    {
        if (! $objetivo->estaBaneado()) {
            return 'Esta cuenta no está baneada.';
        }

        if ($objetivo->hasAnyRole(self::ROLES_ADMIN) && ! $actor->hasRole('superadmin')) {
            return 'Solo un superadministrador puede reactivar a un administrador.';
        }

        DB::transaction(function () use ($objetivo) {
            $motivoAnterior = $objetivo->motivo_baneo;

            $objetivo->forceFill([
                'baneado_en'   => null,
                'motivo_baneo' => null,
                'baneado_por'  => null,
            ])->save();

            Auditoria::registrar('usuario.reactivado', 'user', $objetivo->id, ['motivo_baneo' => $motivoAnterior], null);
        });

        return null;
    }

    /** Cierra sesiones abiertas y revoca tokens: el baneo debe surtir efecto de inmediato. */
    private function cerrarAccesosDe(User $usuario): void
    {
        $usuario->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->id)->delete();
        }
    }

    private function existeOtroAdministradorActivo(User $excluido): bool
    {
        return User::where('id', '!=', $excluido->id)
            ->whereNull('baneado_en')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', self::ROLES_ADMIN))
            ->exists();
    }
}
