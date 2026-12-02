<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta baneada pierde el acceso en la siguiente petición, aunque tuviera la sesión abierta.
 *
 *  - Web: se cierra la sesión y se manda al login con el aviso.
 *  - API (token Bearer): 403. Se usa después de auth:sanctum para que $request->user() sea el del token.
 */
class RechazarCuentasBaneadas
{
    public const MENSAJE = 'Tu cuenta está suspendida por incumplir las normas de OficiosYa. Si crees que es un error, escribe a soporte.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null || ! $usuario->estaBaneado()) {
            return $next($request);
        }

        if ($request->is('api/*') || ! $request->hasSession()) {
            return response()->json(['message' => self::MENSAJE], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', self::MENSAJE);
    }
}
