<?php

namespace App\Models;

use App\Enums\AlcancePromocion;
use App\Enums\CanalPedido;
use App\Enums\TipoDescuentoPromocion;
use App\Models\Concerns\Auditable;
use Database\Factories\PromocionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Promoción comercial. Se administra desde el ERP; el cálculo vive en `MotorPromociones`.
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property TipoDescuentoPromocion $tipo_descuento
 * @property string|null $porcentaje
 * @property int|null $monto_centavos
 * @property AlcancePromocion $alcance
 * @property int $minimo_compra_centavos
 * @property Carbon $inicia_en
 * @property Carbon|null $termina_en
 * @property int|null $limite_usos_total
 * @property int|null $limite_usos_por_cliente
 * @property bool $acumulable
 * @property int $prioridad
 * @property bool $canal_tienda_en_linea
 * @property bool $canal_punto_venta
 * @property bool $requiere_cupon
 * @property bool $activa
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Promocion extends Model
{
    /** @use HasFactory<PromocionFactory> */
    use Auditable, HasFactory;

    protected $table = 'promociones';

    protected string $moduloAuditoria = 'punto_venta';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nombre', 'descripcion', 'tipo_descuento', 'porcentaje', 'monto_centavos', 'alcance', 'minimo_compra_centavos',
        'inicia_en', 'termina_en', 'limite_usos_total', 'limite_usos_por_cliente', 'acumulable', 'prioridad',
        'canal_tienda_en_linea', 'canal_punto_venta', 'requiere_cupon', 'activa',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_descuento' => TipoDescuentoPromocion::class,
            'monto_centavos' => 'integer',
            'alcance' => AlcancePromocion::class,
            'minimo_compra_centavos' => 'integer',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
            'limite_usos_total' => 'integer',
            'limite_usos_por_cliente' => 'integer',
            'acumulable' => 'boolean',
            'prioridad' => 'integer',
            'canal_tienda_en_linea' => 'boolean',
            'canal_punto_venta' => 'boolean',
            'requiere_cupon' => 'boolean',
            'activa' => 'boolean',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return list<CanalPedido>
     */
    public function canales(): array
    {
        return array_values(array_filter([
            $this->canal_tienda_en_linea ? CanalPedido::TiendaEnLinea : null,
            $this->canal_punto_venta ? CanalPedido::PuntoVenta : null,
        ]));
    }

    /**
     * @return HasMany<ReglaPromocion, $this>
     */
    public function reglas(): HasMany
    {
        return $this->hasMany(ReglaPromocion::class, 'promocion_id');
    }

    /**
     * @return HasMany<Cupon, $this>
     */
    public function cupones(): HasMany
    {
        return $this->hasMany(Cupon::class, 'promocion_id');
    }

    /**
     * @return HasMany<AplicacionPromocion, $this>
     */
    public function aplicaciones(): HasMany
    {
        return $this->hasMany(AplicacionPromocion::class, 'promocion_id');
    }
}
