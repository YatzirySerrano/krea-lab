<?php

namespace App\Models;

use App\Enums\EstadoAplicacion;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aplicación de un pago a un documento de saldo.
 *
 * @property int $id
 * @property int $pago_id
 * @property int $documento_saldo_id
 * @property int $monto_centavos
 * @property Carbon $aplicado_en
 * @property int $periodo_financiero_id
 * @property EstadoAplicacion $estado
 * @property int|null $revierte_a_id
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AplicacionPago extends Model
{
    use RegistroFinanciero;

    protected $table = 'aplicaciones_pago';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pago_id' => 'integer',
            'documento_saldo_id' => 'integer',
            'monto_centavos' => 'integer',
            'aplicado_en' => 'datetime',
            'periodo_financiero_id' => 'integer',
            'estado' => EstadoAplicacion::class,
            'revierte_a_id' => 'integer',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pago, $this>
     */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    /**
     * @return BelongsTo<DocumentoSaldo, $this>
     */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoSaldo::class, 'documento_saldo_id');
    }
}
