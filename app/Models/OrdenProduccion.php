<?php

namespace App\Models;

use App\Enums\EstadoOrdenProduccion;
use App\Enums\OrigenOrdenProduccion;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/**
 * Orden de producción (PRODUCTION.md §1). Estado, cantidades y costos solo cambian por Actions de
 * `App\Actions\Produccion`; nunca se elimina (se cancela).
 *
 * Los costos (instantánea estándar y costo real) no se registran en la bitácora general: solo los consulta quien
 * tiene `produccion.costos.consultar`.
 *
 * @property int $id
 * @property string $folio
 * @property OrigenOrdenProduccion $origen
 * @property int|null $pedido_id
 * @property int|null $linea_pedido_id
 * @property int $numero_division
 * @property int|null $orden_origen_id
 * @property int $producto_id
 * @property int $variante_producto_id
 * @property int $receta_id
 * @property int|null $version_receta_id
 * @property int $almacen_id
 * @property int|null $maquina_id
 * @property EstadoOrdenProduccion $estado
 * @property int $prioridad
 * @property CarbonImmutable|null $fecha_compromiso
 * @property string $cantidad_planeada
 * @property string $cantidad_producida
 * @property string $cantidad_aprobada
 * @property string $cantidad_rechazada
 * @property string|null $motivo_rechazo
 * @property string|null $motivo_cancelacion
 * @property string|null $motivo_pausa
 * @property array<string, mixed>|null $instantanea_costo_estandar
 * @property int|null $costo_estimado_materiales_centavos
 * @property int|null $costo_estimado_insumos_centavos
 * @property int|null $costo_estimado_empaque_centavos
 * @property int|null $costo_estimado_maquina_centavos
 * @property int|null $costo_estimado_mano_obra_centavos
 * @property int|null $costo_estimado_indirectos_centavos
 * @property int|null $costo_estimado_otros_centavos
 * @property int|null $costo_estimado_total_centavos
 * @property int|null $costo_real_materiales_centavos
 * @property int|null $costo_real_insumos_centavos
 * @property int|null $costo_real_empaque_centavos
 * @property int|null $costo_real_maquina_centavos
 * @property int|null $costo_real_mano_obra_centavos
 * @property int|null $costo_real_indirectos_centavos
 * @property int|null $costo_real_otros_centavos
 * @property int|null $costo_real_total_centavos
 * @property int|null $costo_merma_centavos
 * @property CarbonImmutable|null $planificada_en
 * @property CarbonImmutable|null $liberada_en
 * @property CarbonImmutable|null $iniciada_en
 * @property CarbonImmutable|null $terminada_en
 * @property CarbonImmutable|null $finalizada_en
 * @property string|null $notas
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OrdenProduccion extends Model
{
    use Auditable;

    public const array COMPONENTES_COSTO = ['materiales', 'insumos', 'empaque', 'maquina', 'mano_obra', 'indirectos', 'otros', 'total'];

    protected $table = 'ordenes_produccion';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new LogicException('Una orden de producción no se elimina; se cancela.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origen' => OrigenOrdenProduccion::class,
            'estado' => EstadoOrdenProduccion::class,
            'numero_division' => 'integer',
            'prioridad' => 'integer',
            'fecha_compromiso' => 'date',
            'cantidad_planeada' => 'decimal:4',
            'cantidad_producida' => 'decimal:4',
            'cantidad_aprobada' => 'decimal:4',
            'cantidad_rechazada' => 'decimal:4',
            'instantanea_costo_estandar' => 'array',
            ...array_fill_keys(array_map(fn (string $c): string => "costo_estimado_{$c}_centavos", self::COMPONENTES_COSTO), 'integer'),
            ...array_fill_keys(array_map(fn (string $c): string => "costo_real_{$c}_centavos", self::COMPONENTES_COSTO), 'integer'),
            'costo_merma_centavos' => 'integer',
            'planificada_en' => 'datetime',
            'liberada_en' => 'datetime',
            'iniciada_en' => 'datetime',
            'terminada_en' => 'datetime',
            'finalizada_en' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return [
            'instantanea_costo_estandar',
            'costo_merma_centavos',
            ...array_map(fn (string $c): string => "costo_estimado_{$c}_centavos", self::COMPONENTES_COSTO),
            ...array_map(fn (string $c): string => "costo_real_{$c}_centavos", self::COMPONENTES_COSTO),
        ];
    }

    /**
     * Prioridad: 1 alta, 2 normal, 3 baja.
     */
    public function etiquetaPrioridad(): string
    {
        return match ($this->prioridad) {
            1 => 'Alta',
            3 => 'Baja',
            default => 'Normal',
        };
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<LineaPedido, $this>
     */
    public function lineaPedido(): BelongsTo
    {
        return $this->belongsTo(LineaPedido::class, 'linea_pedido_id');
    }

    /**
     * @return BelongsTo<OrdenProduccion, $this>
     */
    public function ordenOrigen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'orden_origen_id');
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Receta, $this>
     */
    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    /**
     * @return BelongsTo<VersionReceta, $this>
     */
    public function versionReceta(): BelongsTo
    {
        return $this->belongsTo(VersionReceta::class, 'version_receta_id');
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<ConsumoOrdenProduccion, $this>
     */
    public function consumos(): HasMany
    {
        return $this->hasMany(ConsumoOrdenProduccion::class, 'orden_produccion_id')->orderBy('id');
    }

    /**
     * @return HasMany<TiempoOrdenProduccion, $this>
     */
    public function tiempos(): HasMany
    {
        return $this->hasMany(TiempoOrdenProduccion::class, 'orden_produccion_id')->orderBy('inicio')->orderBy('id');
    }

    /**
     * @return HasMany<EventoOrdenProduccion, $this>
     */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoOrdenProduccion::class, 'orden_produccion_id')->orderBy('id');
    }

    /**
     * @return HasMany<OrdenProduccion, $this>
     */
    public function retrabajos(): HasMany
    {
        return $this->hasMany(self::class, 'orden_origen_id');
    }

    /**
     * @return MorphMany<MovimientoInventario, $this>
     */
    public function movimientosInventario(): MorphMany
    {
        return $this->morphMany(MovimientoInventario::class, 'origen')->orderBy('id');
    }

    /**
     * @return MorphMany<ActividadEmpleado, $this>
     */
    public function actividades(): MorphMany
    {
        return $this->morphMany(ActividadEmpleado::class, 'asignable');
    }
}
