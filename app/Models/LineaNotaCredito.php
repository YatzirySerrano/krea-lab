<?php

namespace App\Models;

use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de nota de crédito; `cantidad` 0 en bonificaciones sin mercancía.
 *
 * @property int $id
 * @property int $nota_credito_id
 * @property int $linea_venta_id
 * @property string $cantidad
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property bool $reingresa_inventario
 * @property bool $revendible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaNotaCredito extends Model
{
    use RegistroFinanciero;

    protected $table = 'lineas_nota_credito';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nota_credito_id' => 'integer',
            'linea_venta_id' => 'integer',
            'cantidad' => 'decimal:4',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'reingresa_inventario' => 'boolean',
            'revendible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<NotaCredito, $this>
     */
    public function notaCredito(): BelongsTo
    {
        return $this->belongsTo(NotaCredito::class, 'nota_credito_id');
    }

    /**
     * @return BelongsTo<LineaVenta, $this>
     */
    public function lineaVenta(): BelongsTo
    {
        return $this->belongsTo(LineaVenta::class, 'linea_venta_id');
    }
}
