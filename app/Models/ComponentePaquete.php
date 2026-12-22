<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Componente de un producto tipo paquete: una variante de otro producto y cuántas unidades lleva cada paquete.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $variante_producto_id
 * @property string $cantidad
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ComponentePaquete extends Model
{
    use Auditable;

    protected $table = 'componentes_paquete';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['producto_id', 'variante_producto_id', 'cantidad', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'orden' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function paquete(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }
}
