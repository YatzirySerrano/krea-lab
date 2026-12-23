<?php

namespace App\Models;

use App\Enums\EstadoSesionCaja;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Sesión (turno) de un cajero en una caja. Se abre con fondo contado y se cierra con corte; no se reabre ni se
 * borra. Solo cambian las columnas del cierre.
 *
 * @property int $id
 * @property string $folio
 * @property int $caja_id
 * @property int $usuario_id
 * @property EstadoSesionCaja $estado
 * @property int|null $caja_abierta_id
 * @property int|null $usuario_abierto_id
 * @property Carbon $abierta_en
 * @property int $fondo_inicial_centavos
 * @property int $saldo_apertura_centavos
 * @property string|null $notas_apertura
 * @property string $clave_apertura
 * @property Carbon|null $cerrada_en
 * @property int|null $cerrada_por
 * @property int|null $efectivo_esperado_centavos
 * @property int|null $efectivo_contado_centavos
 * @property int|null $diferencia_centavos
 * @property list<array{denominacion_centavos: int, cantidad: int}>|null $arqueo
 * @property string|null $notas_cierre
 * @property string|null $clave_cierre
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SesionCaja extends Model
{
    use RegistroFinanciero;

    protected $table = 'sesiones_caja';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(function (SesionCaja $sesion): void {
            if ($sesion->getOriginal('estado') === EstadoSesionCaja::Cerrada && $sesion->isDirty()) {
                throw new LogicException('Una sesión de caja cerrada no se reabre ni se modifica.');
            }
        });
    }

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return [
            'estado', 'caja_abierta_id', 'usuario_abierto_id', 'cerrada_en', 'cerrada_por', 'efectivo_esperado_centavos',
            'efectivo_contado_centavos', 'diferencia_centavos', 'arqueo', 'notas_cierre', 'clave_cierre',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'caja_id' => 'integer',
            'usuario_id' => 'integer',
            'estado' => EstadoSesionCaja::class,
            'caja_abierta_id' => 'integer',
            'usuario_abierto_id' => 'integer',
            'abierta_en' => 'datetime',
            'fondo_inicial_centavos' => 'integer',
            'saldo_apertura_centavos' => 'integer',
            'cerrada_en' => 'datetime',
            'cerrada_por' => 'integer',
            'efectivo_esperado_centavos' => 'integer',
            'efectivo_contado_centavos' => 'integer',
            'diferencia_centavos' => 'integer',
            'arqueo' => 'array',
        ];
    }

    public function estaAbierta(): bool
    {
        return $this->estado === EstadoSesionCaja::Abierta;
    }

    /**
     * @return BelongsTo<Caja, $this>
     */
    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'caja_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    /**
     * @return HasMany<MovimientoCaja, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'sesion_caja_id');
    }

    /**
     * @return HasMany<VentaSesionCaja, $this>
     */
    public function ventas(): HasMany
    {
        return $this->hasMany(VentaSesionCaja::class, 'sesion_caja_id');
    }

    /**
     * @return HasMany<PagoSesionCaja, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoSesionCaja::class, 'sesion_caja_id');
    }
}
