<?php

namespace App\Models;

use App\Enums\FuenteGarantia;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Garantía de una línea de venta. Su vigencia queda fija al registrarse (solo inserción).
 *
 * @property int $id
 * @property int $linea_venta_id
 * @property int $venta_id
 * @property int|null $cliente_id
 * @property int|null $variante_producto_id
 * @property string $descripcion
 * @property string $cantidad
 * @property FuenteGarantia $fuente
 * @property int $dias_vigencia
 * @property string|null $cobertura
 * @property Carbon $inicia_en
 * @property Carbon $vence_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Garantia extends Model
{
    protected $table = 'garantias';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La vigencia de una garantía no cambia.'));
        static::deleting(fn (): never => throw new LogicException('Las garantías no se eliminan.'));
    }

    public function estaVigente(?CarbonInterface $momento = null): bool
    {
        return ($momento ?? Carbon::now())->lessThanOrEqualTo($this->vence_en);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'linea_venta_id' => 'integer',
            'venta_id' => 'integer',
            'cliente_id' => 'integer',
            'variante_producto_id' => 'integer',
            'cantidad' => 'decimal:4',
            'fuente' => FuenteGarantia::class,
            'dias_vigencia' => 'integer',
            'inicia_en' => 'datetime',
            'vence_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LineaVenta, $this>
     */
    public function lineaVenta(): BelongsTo
    {
        return $this->belongsTo(LineaVenta::class, 'linea_venta_id');
    }

    /**
     * @return BelongsTo<Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<ReclamacionGarantia, $this>
     */
    public function reclamaciones(): HasMany
    {
        return $this->hasMany(ReclamacionGarantia::class, 'garantia_id')->orderBy('id');
    }
}
