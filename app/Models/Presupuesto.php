<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Presupuesto financiero por periodo y categoría.
 *
 * @property int $id
 * @property int $periodo_financiero_id
 * @property int $categoria_financiera_id
 * @property int $monto_centavos
 * @property string|null $notas
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Presupuesto extends Model
{
    use Auditable;

    protected $table = 'presupuestos';

    protected string $moduloAuditoria = 'finanzas';

    /**
     * @var list<string>
     */
    protected $fillable = ['periodo_financiero_id', 'categoria_financiera_id', 'monto_centavos', 'notas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'periodo_financiero_id' => 'integer',
            'categoria_financiera_id' => 'integer',
            'monto_centavos' => 'integer',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PeriodoFinanciero, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    /**
     * @return BelongsTo<CategoriaFinanciera, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaFinanciera::class, 'categoria_financiera_id');
    }
}
