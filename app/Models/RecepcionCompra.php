<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Recepción (total o parcial) de una orden de compra.
 *
 * @property int $id
 * @property string $folio
 * @property int $orden_compra_id
 * @property int $almacen_id
 * @property Carbon $fecha
 * @property string|null $notas
 * @property int|null $recibida_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RecepcionCompra extends Model
{
    use Auditable;

    protected $table = 'recepciones_compra';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = ['folio', 'orden_compra_id', 'almacen_id', 'fecha', 'notas', 'recibida_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
        ];
    }

    /**
     * @return BelongsTo<OrdenCompra, $this>
     */
    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return HasMany<LineaRecepcionCompra, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaRecepcionCompra::class, 'recepcion_compra_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibida_por');
    }
}
