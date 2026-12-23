<?php

namespace App\Models;

use App\Enums\EstadoCotizacion;
use App\Models\Concerns\RegistroPosventa;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Versión de una cotización a cliente. Solo el borrador se edita; una enviada se corrige con una nueva versión.
 *
 * @property int $id
 * @property string $uuid
 * @property string $folio
 * @property int $version
 * @property int|null $cotizacion_anterior_id
 * @property int $cliente_id
 * @property EstadoCotizacion $estado
 * @property string $titulo
 * @property string|null $descripcion
 * @property string|null $condiciones
 * @property string|null $notas_internas
 * @property Carbon $vigente_hasta
 * @property int $importe_bruto_centavos
 * @property int $descuento_global_centavos
 * @property int $descuento_centavos
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property int|null $costo_estandar_centavos
 * @property int|null $descuento_autorizado_por
 * @property int|null $enviada_por
 * @property Carbon|null $enviada_en
 * @property string|null $correo_envio
 * @property Carbon|null $respondida_en
 * @property string|null $respuesta_ip
 * @property string|null $respuesta_agente
 * @property int|null $respondida_por
 * @property string|null $motivo_rechazo
 * @property int|null $pedido_id
 * @property int|null $convertida_por
 * @property Carbon|null $convertida_en
 * @property int|null $cancelada_por
 * @property Carbon|null $cancelada_en
 * @property string|null $motivo_cancelacion
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Cotizacion extends Model
{
    use RegistroPosventa;

    protected $table = 'cotizaciones';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    public function folioVersion(): string
    {
        return "{$this->folio}-v{$this->version}";
    }

    /**
     * La vigencia termina al final del día `vigente_hasta` en la zona comercial.
     */
    public function finVigencia(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->vigente_hasta->format('Y-m-d'), Formato::zonaHoraria())->endOfDay()->utc();
    }

    public function estaVencida(): bool
    {
        return CarbonImmutable::now()->greaterThan($this->finVigencia());
    }

    /**
     * Estado presentado: una enviada fuera de vigencia se muestra como vencida (no puede aceptarse).
     */
    public function estadoPresentado(): string
    {
        return $this->estado === EstadoCotizacion::Enviada && $this->estaVencida() ? 'vencida' : $this->estado->value;
    }

    public function etiquetaEstado(): string
    {
        return $this->estadoPresentado() === 'vencida' ? 'Vencida' : $this->estado->etiqueta();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'cotizacion_anterior_id' => 'integer',
            'cliente_id' => 'integer',
            'estado' => EstadoCotizacion::class,
            'vigente_hasta' => 'date',
            'importe_bruto_centavos' => 'integer',
            'descuento_global_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'costo_estandar_centavos' => 'integer',
            'enviada_en' => 'datetime',
            'respondida_en' => 'datetime',
            'pedido_id' => 'integer',
            'convertida_en' => 'datetime',
            'cancelada_en' => 'datetime',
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
     * @return HasMany<LineaCotizacion, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaCotizacion::class, 'cotizacion_id')->orderBy('orden')->orderBy('id');
    }

    /**
     * @return BelongsTo<Cotizacion, $this>
     */
    public function anterior(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cotizacion_anterior_id');
    }

    /**
     * @return HasMany<Cotizacion, $this>
     */
    public function versiones(): HasMany
    {
        return $this->hasMany(self::class, 'folio', 'folio')->orderBy('version');
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }
}
