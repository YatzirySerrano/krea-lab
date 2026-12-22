<?php

namespace App\Models;

use App\Enums\EstadoCotizacionProveedor;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cotización recibida de un proveedor. Sus precios son precios de adquisición: solo se muestran con
 * `VisibilidadPreciosCompra::preciosOrden()`, y sus importes no se copian a la bitácora de auditoría.
 *
 * @property int $id
 * @property string $folio
 * @property int $proveedor_id
 * @property int|null $solicitud_compra_id
 * @property int|null $orden_compra_id
 * @property EstadoCotizacionProveedor $estado
 * @property string|null $referencia_proveedor
 * @property Carbon $fecha_cotizacion
 * @property Carbon|null $vigente_hasta
 * @property int|null $dias_entrega
 * @property string|null $condiciones
 * @property int $subtotal_centavos
 * @property int $impuestos_centavos
 * @property int $total_centavos
 * @property string|null $archivo_ruta
 * @property string|null $archivo_nombre
 * @property string|null $archivo_tipo_mime
 * @property int|null $archivo_tamano_bytes
 * @property int|null $registrada_por
 * @property int|null $seleccionada_por
 * @property Carbon|null $seleccionada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CotizacionProveedor extends Model
{
    use Auditable;

    protected $table = 'cotizaciones_proveedor';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'folio', 'proveedor_id', 'solicitud_compra_id', 'orden_compra_id', 'estado', 'referencia_proveedor',
        'fecha_cotizacion', 'vigente_hasta', 'dias_entrega', 'condiciones', 'registrada_por', 'seleccionada_por', 'seleccionada_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoCotizacionProveedor::class,
            'fecha_cotizacion' => 'date',
            'vigente_hasta' => 'date',
            'dias_entrega' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuestos_centavos' => 'integer',
            'total_centavos' => 'integer',
            'archivo_tamano_bytes' => 'integer',
            'seleccionada_en' => 'datetime',
        ];
    }

    /**
     * Los importes ofertados son precios de adquisición; la ruta interna del archivo no aporta a la bitácora.
     *
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return ['subtotal_centavos', 'impuestos_centavos', 'total_centavos', 'archivo_ruta'];
    }

    /**
     * Vigente si no tiene fecha de vigencia o si la fecha (inclusive) no ha pasado en la zona comercial.
     */
    public function estaVigente(Carbon|string $hoy): bool
    {
        $fecha = is_string($hoy) ? $hoy : $hoy->toDateString();

        return $this->vigente_hasta === null || $this->vigente_hasta->toDateString() >= $fecha;
    }

    /**
     * @return BelongsTo<Proveedor, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    /**
     * @return BelongsTo<SolicitudCompra, $this>
     */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCompra::class, 'solicitud_compra_id');
    }

    /**
     * @return BelongsTo<OrdenCompra, $this>
     */
    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    /**
     * @return HasMany<LineaCotizacionProveedor, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaCotizacionProveedor::class, 'cotizacion_proveedor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }
}
