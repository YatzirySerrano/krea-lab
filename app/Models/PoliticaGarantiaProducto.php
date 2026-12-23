<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vigencia de garantía propia de un producto; prevalece sobre la política general.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $dias_vigencia
 * @property string|null $cobertura
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PoliticaGarantiaProducto extends Model
{
    use Auditable;

    protected $table = 'politicas_garantia_producto';

    protected string $moduloAuditoria = 'posventa';

    /**
     * @var list<string>
     */
    protected $fillable = ['dias_vigencia', 'cobertura'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'producto_id' => 'integer',
            'dias_vigencia' => 'integer',
            'actualizado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }
}
