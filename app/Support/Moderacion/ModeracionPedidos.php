<?php

namespace App\Support\Moderacion;

use App\Models\Servicio;
use App\Models\User;
use App\Support\Auditoria;

/**
 * Aplica el filtro de contenido a las solicitudes de servicio (web y API comparten estas reglas).
 */
final class ModeracionPedidos
{
    public const ACCION_BLOQUEADO = 'pedido.bloqueado_filtro';
    public const ACCION_RETENIDO  = 'pedido.retenido_moderacion';

    /** Mensaje genérico: no dice qué palabra falló para que no sirva de guía para evadir el filtro. */
    public const MENSAJE_BLOQUEO = 'Tu solicitud contiene contenido que no está permitido en OficiosYa. Si crees que es un error, escribe a soporte.';

    /** @return array{nivel: string, categorias: list<string>} */
    public static function evaluar(?string $direccion, ?string $comentarios): array
    {
        if (! config('marketplace.moderacion.habilitada')) {
            return ['nivel' => FiltroContenido::LIMPIO, 'categorias' => []];
        }

        return FiltroContenido::evaluar(
            [$direccion, $comentarios],
            (array) config('marketplace.moderacion.categorias', [])
        );
    }

    /**
     * Deja rastro del intento bloqueado para que el equipo pueda revisar a quién banear.
     * Solo se guardan las categorías y el servicio: no el texto que escribió la persona.
     *
     * @param  list<string>  $categorias
     */
    public static function registrarBloqueo(User $cliente, Servicio $servicio, array $categorias): void
    {
        Auditoria::registrar(self::ACCION_BLOQUEADO, 'user', $cliente->id, null, [
            'servicio_id' => $servicio->id,
            'categorias'  => $categorias,
        ]);
    }

    /** Nombre legible de cada categoría (para el panel de administración). */
    public static function etiquetas(): array
    {
        return collect((array) config('marketplace.moderacion.categorias', []))
            ->map(fn ($def, $clave) => $def['etiqueta'] ?? $clave)
            ->all();
    }
}
