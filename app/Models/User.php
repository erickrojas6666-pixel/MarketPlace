<?php

namespace App\Models;

use App\Services\AlmacenFotos;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $nombre
 * @property string $email
 * @property string $password
 * @property Carbon|null $email_verified_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $baneado_en
 * @property string|null $motivo_baneo
 * @property int|null $baneado_por
 *
 * @property PerfilPrestador|null $perfilPrestador
 * @property Collection|Pedido[] $pedidos
 * @property Collection|Resena[] $resenas
 * @property Collection|Direccione[] $direcciones
 * @property Collection|Mensaje[] $mensajes
 * @property Collection|Disputa[] $disputasAbiertas
 * @property Collection|Disputa[] $disputasMediadas
 * @property Collection|DocumentosVerificacion[] $documentosRevisados
 * @property Collection|LogAuditorium[] $registrosAuditoria
 * @property Collection|SuscripcionesPush[] $suscripcionesPush
 */
/**
 * Implementa MustVerifyEmail: sin esta interfaz el middleware `verified` deja pasar a cualquiera
 * (solo bloquea a los modelos que la implementan).
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $table = 'users';

    /**
     * Solo lo que el propio usuario puede enviar desde un formulario.
     *
     * email_verified_at, estado, google_id, telefono_verificado_en y los campos
     * de 2FA NO van aquí: si algún día se hace ->fill($request->all()), nadie
     * podría verificarse la cuenta ni activarse el 2FA por asignación masiva.
     * Esos campos se escriben de forma explícita ($user->forceFill([...])->save()).
     */
    protected $fillable = [
        'nombre',
        'email',
        'password',
    ];

    /**
     * Nunca deben serializarse hacia Inertia/Vue ni hacia JSON. Se incluyen
     * google_id y two_factor_code por adelantado: si esas columnas se agregan
     * a la BD, ya nacen protegidas.
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'two_factor_code',
        'foto_path', // la ruta no viaja; el frontend recibe foto_url
        'motivo_baneo', // nota interna de moderación: solo la lee el panel de administración
        'baneado_por',
    ];

    /** URL pública de la miniatura de perfil (null si no hay foto). */
    protected $appends = ['foto_url'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'baneado_en'        => 'datetime',
        ];
    }

    /**
     * Miniatura (400 px) de la foto de perfil. Se lee de $attributes para no fallar
     * cuando la consulta no seleccionó la columna (p. ej. 'cliente:id,nombre').
     */
    protected function fotoUrl(): Attribute
    {
        return Attribute::get(function () {
            $ruta = $this->attributes['foto_path'] ?? null;

            return $ruta ? app(AlmacenFotos::class)->urlPublica(AlmacenFotos::miniaturaDe($ruta)) : null;
        });
    }

    /* -----------------------------------------------------------------
     | Atajos de rol (evitan repetir cadenas de roles en controladores)
     |-----------------------------------------------------------------*/

    public function esAdmin(): bool
    {
        return $this->hasAnyRole(['admin', 'superadmin']);
    }

    /** Cuenta suspendida por un administrador: no inicia sesión, no usa la API ni aparece en el catálogo. */
    public function estaBaneado(): bool
    {
        return $this->baneado_en !== null;
    }

    public function scopeNoBaneados(Builder $query): Builder
    {
        return $query->whereNull('baneado_en');
    }

    public function esPrestador(): bool
    {
        return $this->hasRole('prestador');
    }

    /** Prestador con perfil aprobado por el Verificador (RF-08). */
    public function esPrestadorVerificado(): bool
    {
        return $this->esPrestador()
            && $this->perfilPrestador?->estaVerificado() === true;
    }

    /* -----------------------------------------------------------------
     | Relaciones (llaves foráneas verificadas contra marketplace.sql)
     |-----------------------------------------------------------------*/

    public function perfilPrestador(): HasOne
    {
        return $this->hasOne(PerfilPrestador::class, 'user_id');
    }

    /** Pedidos que el usuario hizo como cliente. */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'cliente_id');
    }

    /** Reseñas que el usuario escribió como cliente (resenas.cliente_id). */
    public function resenas(): HasMany
    {
        return $this->hasMany(Resena::class, 'cliente_id');
    }

    public function direcciones(): HasMany
    {
        return $this->hasMany(Direccione::class, 'user_id');
    }

    /** Mensajes de chat enviados (mensajes.emisor_id). */
    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class, 'emisor_id');
    }

    /** Disputas que el usuario abrió como cliente (disputas.abierta_por). */
    public function disputasAbiertas(): HasMany
    {
        return $this->hasMany(Disputa::class, 'abierta_por');
    }

    /** Disputas que atiende como mediador (disputas.mediador_id). */
    public function disputasMediadas(): HasMany
    {
        return $this->hasMany(Disputa::class, 'mediador_id');
    }

    /** Documentos de verificación que revisó (documentos_verificacion.revisado_por). */
    public function documentosRevisados(): HasMany
    {
        return $this->hasMany(DocumentosVerificacion::class, 'revisado_por');
    }

    /** Acciones del personal registradas en la bitácora (log_auditoria.actor_id). */
    public function registrosAuditoria(): HasMany
    {
        return $this->hasMany(LogAuditorium::class, 'actor_id');
    }

    public function suscripcionesPush(): HasMany
    {
        return $this->hasMany(SuscripcionesPush::class, 'user_id');
    }
}