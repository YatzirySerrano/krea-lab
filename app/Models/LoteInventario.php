<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\LoteInventarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lote de un artículo que controla lotes. Solo trazabilidad: el costo promedio sigue siendo global por artículo.
 *
 * @property int $id
 * @property int $articulo_inventario_id
 * @property string $codigo
 * @property Carbon|null $fecha_fabricacion
 * @property Carbon|null $fecha_caducidad
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LoteInventario extends Model
{
    /** @use HasFactory<LoteInventarioFactory> */
    use Auditable, HasFactory;

    protected $table = 'lotes_inventario';

    protected string $moduloAuditoria = 'inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['articulo_inventario_id', 'codigo', 'fecha_fabricacion', 'fecha_caducidad', 'notas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_fabricacion' => 'date',
            'fecha_caducidad' => 'date',
        ];
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return HasMany<Existencia, $this>
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'lote_inventario_id');
    }

    /**
     * @return HasMany<MovimientoInventario, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'lote_inventario_id');
    }
}
