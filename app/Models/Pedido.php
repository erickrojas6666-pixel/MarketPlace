<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * @property int $id
 * @property int $cliente_id
 * @property int $servicio_id
 * @property string $estado
 * @property string $direccion_servicio
 * @property \Carbon\Carbon|null $fecha_programada
 * @property string|null $comentarios
 * @property string|null $moderacion_estado
 * @property array|null $moderacion_motivos
 * @property-read User $cliente
 * @property-read User $user
 * @property-read Servicio $servicio
 * @property-read PerfilPrestador|null $prestador
 * @property-read Resena|null $resena
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Resena> $resenas
 */
class Pedido extends Model
{
    use HasFactory;

    // Flujo (RF-24): pendiente(solicitado) → cotizado → aceptado → pagado → en_progreso
    //                → completado → confirmado / en_disputa / cancelado
    public const PENDIENTE   = 'pendiente';
    public const COTIZADO    = 'cotizado';
    public const RECHAZADO   = 'rechazado';
    public const ACEPTADO    = 'aceptado';
    public const PAGADO      = 'pagado';
    public const EN_PROGRESO = 'en_progreso';
    public const COMPLETADO  = 'completado';
    public const CONFIRMADO  = 'confirmado';
    public const EN_DISPUTA  = 'en_disputa';
    public const CANCELADO   = 'cancelado';

    /** Mismos valores que el ENUM de la BD. */
    public const ESTADOS = [
        self::PENDIENTE,
        self::COTIZADO,
        self::RECHAZADO,
        self::ACEPTADO,
        self::PAGADO,
        self::EN_PROGRESO,
        self::COMPLETADO,
        self::CONFIRMADO,
        self::EN_DISPUTA,
        self::CANCELADO,
    ];

    /** Estados sin salida: el pedido terminó. */
    public const FINALES = [
        self::RECHAZADO,
        self::CONFIRMADO,
        self::CANCELADO,
    ];

    // Moderación del texto de la solicitud (ver App\Support\Moderacion). NULL = sin hallazgos.
    public const MOD_EN_REVISION = 'en_revision'; // retenido: el prestador aún no lo ve
    public const MOD_APROBADO    = 'aprobado';    // un administrador lo liberó
    public const MOD_RECHAZADO   = 'rechazado';   // un administrador lo rechazó (el pedido queda cancelado)

    protected $table = 'pedidos';

    /** 'estado' sigue asignable porque los controladores actuales lo usan; pasará a la máquina de estados. */
    protected $fillable = [
        'cliente_id',
        'servicio_id',
        'estado',
        'direccion_servicio',
        'fecha_programada',
        'comentarios',
    ];

    /**
     * Datos internos de moderación: no viajan al cliente ni al prestador (así no se revela
     * qué palabras dispararon el filtro). Los campos de moderación NO son asignables en masa:
     * se escriben con forceFill() desde el flujo de moderación.
     */
    protected $hidden = [
        'moderacion_motivos',
        'moderado_por',
        'moderado_en',
    ];

    protected $casts = [
        'cliente_id'       => 'integer',
        'servicio_id'      => 'integer',
        'fecha_programada' => 'datetime',
        'moderacion_motivos' => 'array',
        'moderado_en'      => 'datetime',
    ];

    /** Retenido por el filtro, a la espera de que un administrador lo revise. */
    public function enRevision(): bool
    {
        return $this->moderacion_estado === self::MOD_EN_REVISION;
    }

    /** El prestador no debe ver pedidos retenidos ni los que moderación rechazó. */
    public function ocultoParaPrestador(): bool
    {
        return in_array($this->moderacion_estado, [self::MOD_EN_REVISION, self::MOD_RECHAZADO], true);
    }

    /** Pedidos que el prestador puede ver (sin filtro de moderación, o ya aprobados). */
    public function scopeVisibleParaPrestador(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('moderacion_estado')
                ->orWhere('moderacion_estado', self::MOD_APROBADO);
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    /** Alias de cliente(): lo usan controladores y vistas existentes. */
    public function user(): BelongsTo
    {
        return $this->cliente();
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    /** El prestador se obtiene a través del servicio (pedidos no tiene prestador_id). */
    public function prestador(): HasOneThrough
    {
        return $this->hasOneThrough(
            PerfilPrestador::class,
            Servicio::class,
            'id',                    // servicios.id
            'id',                    // perfiles_prestador.id
            'servicio_id',           // pedidos.servicio_id
            'perfil_prestador_id'    // servicios.perfil_prestador_id
        );
    }

    public function resena(): HasOne
    {
        return $this->hasOne(Resena::class);
    }

    /** Disputa del pedido (RF-38); como mucho una. */
    public function disputa(): HasOne
    {
        return $this->hasOne(Disputa::class, 'pedido_id');
    }

    /** Evidencia fotográfica (antes / durante / después), en almacenamiento privado. */
    public function evidencias(): HasMany
    {
        return $this->hasMany(FotoEvidencia::class, 'pedido_id');
    }

    public function resenas(): HasMany
    {
        return $this->hasMany(Resena::class);
    }

    /** Chat del pedido (RF-22), en orden de envío. */
    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class, 'pedido_id')->orderBy('id');
    }
}