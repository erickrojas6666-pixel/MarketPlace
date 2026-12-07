<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Defensas compartidas por el login web y el de la API contra el abuso de credenciales.
 *
 * 1. Fuerza bruta distribuida: el límite "correo + IP" se esquiva rotando de IP, así que además
 *    se limita por CUENTA (solo el correo). Tras MAX_INTENTOS_CUENTA fallos la cuenta se enfría
 *    DECAY_CUENTA segundos, sin importar de dónde vengan. Se paga el precio de que alguien pueda
 *    "enfriar" la cuenta ajena a propósito, a cambio de que no se pueda adivinar su contraseña.
 *
 * 2. Enumeración por tiempo: si el correo no existe se compara igualmente contra un hash de
 *    relleno del mismo costo, para que ambas respuestas tarden lo mismo.
 */
final class ProteccionLogin
{
    public const MAX_INTENTOS_CUENTA = 20;
    public const DECAY_CUENTA        = 900; // 15 min

    private static function llaveCuenta(string $email): string
    {
        return 'login:cuenta:'.Str::transliterate(Str::lower(trim($email)));
    }

    public static function cuentaBloqueada(string $email): bool
    {
        return RateLimiter::tooManyAttempts(self::llaveCuenta($email), self::MAX_INTENTOS_CUENTA);
    }

    public static function segundosDeBloqueoDeCuenta(string $email): int
    {
        return RateLimiter::availableIn(self::llaveCuenta($email));
    }

    public static function registrarFalloDeCuenta(string $email): void
    {
        RateLimiter::hit(self::llaveCuenta($email), self::DECAY_CUENTA);
    }

    public static function limpiarCuenta(string $email): void
    {
        RateLimiter::clear(self::llaveCuenta($email));
    }

    /**
     * Compara la contraseña con el hash del usuario o, si no existe, con uno de relleno que
     * cuesta lo mismo. Devuelve true solo si el usuario existe y la contraseña coincide.
     */
    public static function verificar(string $password, ?string $hashDelUsuario): bool
    {
        $coincide = Hash::check($password, $hashDelUsuario ?? self::hashDeRelleno());

        return $hashDelUsuario !== null && $coincide;
    }

    /**
     * Hash que nadie conoce, generado una sola vez con la configuración de hashing vigente
     * (el costo forma parte de la llave: si cambian las rondas, se regenera).
     */
    private static function hashDeRelleno(): string
    {
        $llave = 'login:hash_relleno:'.md5(json_encode(config('hashing')));

        return Cache::rememberForever($llave, fn () => Hash::make(Str::random(40)));
    }
}
