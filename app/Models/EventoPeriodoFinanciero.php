<?php

namespace App\Models;

use App\Enums\AccionPeriodo;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Historial inmutable de cierres y reaperturas.
 *
 * @property int $id
 * @property int $periodo_financiero_id
 * @property AccionPeriodo $accion
 * @property string|null $motivo
 * @property array<string, mixed>|null $resumen
 * @property int $usuario_id
 * @property Carbon $ocurrio_en
 */
class EventoPeriodoFinanciero extends Model
{
    use RegistroFinanciero;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'eventos_periodo_financiero';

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
            'periodo_financiero_id' => 'integer',
            'accion' => AccionPeriodo::class,
            'resumen' => 'array',
            'usuario_id' => 'integer',
            'ocurrio_en' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
