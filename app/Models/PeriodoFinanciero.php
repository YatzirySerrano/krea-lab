<?php

namespace App\Models;

use App\Enums\EstadoPeriodoFinanciero;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Periodo mensual en zona comercial; límites en UTC (`termina_en` exclusivo).
 *
 * @property int $id
 * @property int $anio
 * @property int $mes
 * @property Carbon $inicia_en
 * @property Carbon $termina_en
 * @property EstadoPeriodoFinanciero $estado
 * @property int|null $cerrado_por
 * @property Carbon|null $cerrado_en
 * @property array<string, mixed>|null $resumen
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PeriodoFinanciero extends Model
{
    use RegistroFinanciero;

    protected $table = 'periodos_financieros';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado', 'cerrado_por', 'cerrado_en', 'resumen'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'mes' => 'integer',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
            'estado' => EstadoPeriodoFinanciero::class,
            'cerrado_por' => 'integer',
            'cerrado_en' => 'datetime',
            'resumen' => 'array',
        ];
    }

    /**
     * @return HasMany<EventoPeriodoFinanciero, $this>
     */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoPeriodoFinanciero::class, 'periodo_financiero_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }
}
