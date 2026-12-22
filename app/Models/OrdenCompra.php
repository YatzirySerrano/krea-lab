<?php

namespace App\Models;

use App\Enums\EstadoOrdenCompra;
use App\Models\Concerns\Auditable;
use Database\Factories\OrdenCompraFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Orden de compra. Totales calculados en el servidor.
 *
 * @property int $id
 * @property string $folio
 * @property int $proveedor_id
 * @property int $almacen_id
 * @property int|null $solicitud_compra_id
 * @property EstadoOrdenCompra $estado
 * @property Carbon $fecha_emision
 * @property Carbon|null $fecha_esperada
 * @property int $subtotal_centavos
 * @property int $impuestos_centavos
 * @property int $total_centavos
 * @property string|null $notas
 * @property string|null $motivo_cancelacion
 * @property int|null $creada_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OrdenCompra extends Model
{
    /** @use HasFactory<OrdenCompraFactory> */
    use Auditable, HasFactory;

    protected $table = 'ordenes_compra';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = ['folio', 'proveedor_id', 'almacen_id', 'solicitud_compra_id', 'estado', 'fecha_emision', 'fecha_esperada', 'notas', 'motivo_cancelacion', 'creada_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoOrdenCompra::class,
            'fecha_emision' => 'date',
            'fecha_esperada' => 'date',
            'subtotal_centavos' => 'integer',
            'impuestos_centavos' => 'integer',
            'total_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Proveedor, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * Solicitud de compra de la que nació la orden (si la hay).
     *
     * @return BelongsTo<SolicitudCompra, $this>
     */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCompra::class, 'solicitud_compra_id');
    }

    /**
     * Cotización ganadora de la que se generó la orden (si la hay).
     *
     * @return HasOne<CotizacionProveedor, $this>
     */
    public function cotizacion(): HasOne
    {
        return $this->hasOne(CotizacionProveedor::class, 'orden_compra_id');
    }

    /**
     * @return HasMany<LineaOrdenCompra, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaOrdenCompra::class, 'orden_compra_id');
    }

    /**
     * @return HasMany<RecepcionCompra, $this>
     */
    public function recepciones(): HasMany
    {
        return $this->hasMany(RecepcionCompra::class, 'orden_compra_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }
}
