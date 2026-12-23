<?php

namespace App\Models;

use App\Enums\CanalPedido;
use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Pedido: compromiso comercial con el cliente. Estados por dimensión con máquinas explícitas.
 *
 * @property int $id
 * @property string $folio
 * @property int $cliente_id
 * @property CanalPedido $canal
 * @property EstadoPedido $estado
 * @property EstadoPagoPedido $estado_pago
 * @property EstadoFabricacionPedido $estado_fabricacion
 * @property EstadoEntregaPedido $estado_entrega
 * @property int $importe_bruto_centavos
 * @property int $descuento_global_centavos
 * @property int $descuento_centavos
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property array<string, mixed>|null $direccion_entrega
 * @property array{nombre?: string|null, correo?: string|null, telefono?: string|null}|null $contacto
 * @property Carbon|null $terminos_aceptados_en
 * @property string|null $huella_terminos
 * @property string|null $notas
 * @property string|null $notas_internas
 * @property Carbon|null $confirmado_en
 * @property Carbon|null $entregado_en
 * @property Carbon|null $cancelado_en
 * @property int|null $cancelado_por
 * @property string|null $motivo_cancelacion
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Pedido extends Model
{
    use Auditable;

    protected $table = 'pedidos';

    protected string $moduloAuditoria = 'comercial';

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
            'cliente_id' => 'integer',
            'canal' => CanalPedido::class,
            'estado' => EstadoPedido::class,
            'estado_pago' => EstadoPagoPedido::class,
            'estado_fabricacion' => EstadoFabricacionPedido::class,
            'estado_entrega' => EstadoEntregaPedido::class,
            'importe_bruto_centavos' => 'integer',
            'descuento_global_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'direccion_entrega' => 'array',
            'contacto' => 'array',
            'terminos_aceptados_en' => 'datetime',
            'confirmado_en' => 'datetime',
            'entregado_en' => 'datetime',
            'cancelado_en' => 'datetime',
            'cancelado_por' => 'integer',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<LineaPedido, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaPedido::class, 'pedido_id');
    }

    /**
     * @return HasMany<EventoPedido, $this>
     */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoPedido::class, 'pedido_id');
    }

    /**
     * @return HasMany<Venta, $this>
     */
    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'pedido_id');
    }

    /**
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'pedido_id');
    }

    /**
     * @return HasMany<IntentoPago, $this>
     */
    public function intentosPago(): HasMany
    {
        return $this->hasMany(IntentoPago::class, 'pedido_id');
    }

    /**
     * Envío del pedido de la tienda (módulo tienda en línea).
     *
     * @return HasOne<Envio, $this>
     */
    public function envio(): HasOne
    {
        return $this->hasOne(Envio::class, 'pedido_id');
    }

    /**
     * @return HasMany<ReservaInventario, $this>
     */
    public function reservasInventario(): HasMany
    {
        return $this->hasMany(ReservaInventario::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
