<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Artículo y cantidad solicitados.
 *
 * @property int $id
 * @property int $solicitud_compra_id
 * @property int $articulo_inventario_id
 * @property string $descripcion
 * @property string $cantidad
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaSolicitudCompra extends Model
{
    protected $table = 'lineas_solicitud_compra';

    /**
     * @var list<string>
     */
    protected $fillable = ['solicitud_compra_id', 'articulo_inventario_id', 'descripcion', 'cantidad', 'notas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<SolicitudCompra, $this>
     */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCompra::class, 'solicitud_compra_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }
}
