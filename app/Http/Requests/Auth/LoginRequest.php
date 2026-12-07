<?php

namespace App\Http\Requests\Auth;

use App\Http\Middleware\RechazarCuentasBaneadas;
use App\Support\Auth\ProteccionLogin;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());
            ProteccionLogin::registrarFalloDeCuenta($this->string('email')->toString());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // Las credenciales son correctas, pero la cuenta está suspendida: no se abre la sesión.
        // (Se avisa solo después de validar la contraseña para no revelar qué correos están baneados.)
        if (Auth::user()?->estaBaneado()) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => RechazarCuentasBaneadas::MENSAJE,
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        ProteccionLogin::limpiarCuenta($this->string('email')->toString());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $correo = $this->string('email')->toString();

        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            $seconds = RateLimiter::availableIn($this->throttleKey());
        } elseif (ProteccionLogin::cuentaBloqueada($correo)) {
            // Fuerza bruta distribuida: demasiados fallos contra la cuenta, vengan de la IP que vengan.
            $seconds = ProteccionLogin::segundosDeBloqueoDeCuenta($correo);
        } else {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
