<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saldo por almacén y artículo. Solo lo modifica App\Services\Inventario\ServicioInventario.
 *
 * @property int $id
 * @property int $almacen_id
 * @property int $articulo_inventario_id
 * @property string $cantidad
 * @property string $cantidad_reservada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Existencia extends Model
{
    protected $table = 'existencias';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'cantidad_reservada' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }
}
