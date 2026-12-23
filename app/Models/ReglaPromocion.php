<?php

namespace App\Models;

use App\Enums\TipoObjetivoPromocion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Objetivo (producto, categoría o colección) de una promoción.
 *
 * @property int $id
 * @property int $promocion_id
 * @property TipoObjetivoPromocion $tipo_objetivo
 * @property int $objetivo_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReglaPromocion extends Model
{
    protected $table = 'reglas_promocion';

    /**
     * @var list<string>
     */
    protected $fillable = ['tipo_objetivo', 'objetivo_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'promocion_id' => 'integer',
            'tipo_objetivo' => TipoObjetivoPromocion::class,
            'objetivo_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Promocion, $this>
     */
    public function promocion(): BelongsTo
    {
        return $this->belongsTo(Promocion::class, 'promocion_id');
    }
}
