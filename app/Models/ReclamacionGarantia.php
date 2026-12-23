<?php

namespace App\Models;

use App\Enums\EstadoReclamacionGarantia;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionGarantia;
use App\Models\Concerns\RegistroPosventa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Reclamación sobre una garantía vigente. `costo_centavos` solo viaja con `comercial.costos.consultar`.
 *
 * @property int $id
 * @property string $folio
 * @property int $garantia_id
 * @property int|null $cliente_id
 * @property OrigenPosventa $origen
 * @property EstadoReclamacionGarantia $estado
 * @property string $cantidad
 * @property string $descripcion_falla
 * @property string|null $diagnostico
 * @property int|null $diagnosticada_por
 * @property Carbon|null $diagnosticada_en
 * @property ResolucionGarantia|null $resolucion
 * @property string|null $detalle_resolucion
 * @property int|null $nota_credito_id
 * @property int|null $movimiento_inventario_id
 * @property int|null $costo_centavos
 * @property string|null $motivo_rechazo
 * @property string|null $motivo_cancelacion
 * @property int|null $solicitada_por
 * @property int|null $resuelta_por
 * @property Carbon|null $resuelta_en
 * @property int|null $rechazada_por
 * @property Carbon|null $rechazada_en
 * @property int|null $cancelada_por
 * @property Carbon|null $cancelada_en
 * @property string $clave_idempotencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReclamacionGarantia extends Model
{
    use RegistroPosventa;

    protected $table = 'reclamaciones_garantia';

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
            'garantia_id' => 'integer',
            'cliente_id' => 'integer',
            'origen' => OrigenPosventa::class,
            'estado' => EstadoReclamacionGarantia::class,
            'cantidad' => 'decimal:4',
            'diagnosticada_en' => 'datetime',
            'resolucion' => ResolucionGarantia::class,
            'nota_credito_id' => 'integer',
            'movimiento_inventario_id' => 'integer',
            'costo_centavos' => 'integer',
            'resuelta_en' => 'datetime',
            'rechazada_en' => 'datetime',
            'cancelada_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Garantia, $this>
     */
    public function garantia(): BelongsTo
    {
        return $this->belongsTo(Garantia::class, 'garantia_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return BelongsTo<NotaCredito, $this>
     */
    public function notaCredito(): BelongsTo
    {
        return $this->belongsTo(NotaCredito::class, 'nota_credito_id');
    }
}
