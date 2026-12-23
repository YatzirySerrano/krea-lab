<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarifa de envío de una zona por rango de peso y/o importe.
 *
 * @property int $id
 * @property int $zona_envio_id
 * @property string|null $peso_minimo_gramos
 * @property string|null $peso_maximo_gramos
 * @property int|null $importe_minimo_centavos
 * @property int|null $importe_maximo_centavos
 * @property int $costo_centavos
 * @property int|null $dias_entrega_minimo
 * @property int|null $dias_entrega_maximo
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TarifaEnvio extends Model
{
    use Auditable;

    protected $table = 'tarifas_envio';

    protected string $moduloAuditoria = 'tienda';

    /**
     * @var list<string>
     */
    protected $fillable = ['peso_minimo_gramos', 'peso_maximo_gramos', 'importe_minimo_centavos', 'importe_maximo_centavos', 'costo_centavos', 'dias_entrega_minimo', 'dias_entrega_maximo', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'zona_envio_id' => 'integer',
            'peso_minimo_gramos' => 'decimal:4',
            'peso_maximo_gramos' => 'decimal:4',
            'importe_minimo_centavos' => 'integer',
            'importe_maximo_centavos' => 'integer',
            'costo_centavos' => 'integer',
            'dias_entrega_minimo' => 'integer',
            'dias_entrega_maximo' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * Mínimos inclusivos, máximos exclusivos; un límite vacío no restringe.
     */
    public function aplica(string $pesoGramos, int $importeCentavos): bool
    {
        if ($this->peso_minimo_gramos !== null && Decimal::comparar($pesoGramos, Decimal::normalizar($this->peso_minimo_gramos)) < 0) {
            return false;
        }

        if ($this->peso_maximo_gramos !== null && Decimal::comparar($pesoGramos, Decimal::normalizar($this->peso_maximo_gramos)) >= 0) {
            return false;
        }

        if ($this->importe_minimo_centavos !== null && $importeCentavos < $this->importe_minimo_centavos) {
            return false;
        }

        return $this->importe_maximo_centavos === null || $importeCentavos < $this->importe_maximo_centavos;
    }

    /**
     * @return BelongsTo<ZonaEnvio, $this>
     */
    public function zona(): BelongsTo
    {
        return $this->belongsTo(ZonaEnvio::class, 'zona_envio_id');
    }
}
