<?php

namespace App\Models;

use App\Enums\EstadoSolicitudCompra;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Solicitud interna de compra (sin precios). Al convertirse, la orden de compra la referencia por
 * `ordenes_compra.solicitud_compra_id`: los datos no se duplican.
 *
 * @property int $id
 * @property string $folio
 * @property int $almacen_id
 * @property EstadoSolicitudCompra $estado
 * @property Carbon|null $fecha_requerida
 * @property string|null $justificacion
 * @property string|null $motivo_rechazo
 * @property int|null $solicitada_por
 * @property Carbon|null $enviada_en
 * @property int|null $revisada_por
 * @property Carbon|null $revisada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SolicitudCompra extends Model
{
    use Auditable;

    protected $table = 'solicitudes_compra';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = ['folio', 'almacen_id', 'estado', 'fecha_requerida', 'justificacion', 'motivo_rechazo', 'solicitada_por', 'enviada_en', 'revisada_por', 'revisada_en'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitudCompra::class,
            'fecha_requerida' => 'date',
            'enviada_en' => 'datetime',
            'revisada_en' => 'datetime',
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
     * @return HasMany<LineaSolicitudCompra, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaSolicitudCompra::class, 'solicitud_compra_id');
    }

    /**
     * @return HasMany<OrdenCompra, $this>
     */
    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'solicitud_compra_id');
    }

    /**
     * @return HasMany<CotizacionProveedor, $this>
     */
    public function cotizaciones(): HasMany
    {
        return $this->hasMany(CotizacionProveedor::class, 'solicitud_compra_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitada_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }
}
