<?php

namespace App\Models;

use App\Enums\ClaveTarifaCosteo;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Tarifa de costeo con vigencia. El valor y el inicio de vigencia nunca cambian; solo se cierra `vigente_hasta`
 * cuando se registra la tarifa siguiente.
 *
 * @property int $id
 * @property ClaveTarifaCosteo $clave
 * @property string $valor
 * @property CarbonImmutable $vigente_desde
 * @property CarbonImmutable|null $vigente_hasta
 * @property string|null $notas
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TarifaCosteo extends Model
{
    use Auditable;

    protected $table = 'tarifas_costeo';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = ['clave', 'valor', 'vigente_desde', 'notas', 'creado_por'];

    protected static function booted(): void
    {
        static::updating(function (TarifaCosteo $tarifa): void {
            if (array_diff(array_keys($tarifa->getDirty()), ['vigente_hasta', 'updated_at']) !== []) {
                throw new LogicException('Una tarifa de costeo no se edita; registra una vigencia nueva.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Una tarifa de costeo no se elimina; registra una vigencia nueva.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clave' => ClaveTarifaCosteo::class,
            'valor' => 'decimal:6',
            'vigente_desde' => 'datetime',
            'vigente_hasta' => 'datetime',
        ];
    }

    /**
     * Tarifas vigentes en un instante: vigente_desde ≤ fecha < vigente_hasta (o sin fin).
     *
     * @param  Builder<TarifaCosteo>  $query
     * @return Builder<TarifaCosteo>
     */
    public function scopeVigentesEn(Builder $query, CarbonInterface $fecha): Builder
    {
        return $query->where('vigente_desde', '<=', $fecha)
            ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>', $fecha));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * El valor se audita bajo una clave con «costo» para que el visor de auditoría lo oculte a quien no
     * tiene permiso de costos.
     *
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>
     */
    protected function atributosAuditables(array $atributos): array
    {
        $atributos = array_diff_key($atributos, array_flip(['created_at', 'updated_at']));

        if (array_key_exists('valor', $atributos)) {
            $atributos['valor_costo'] = $atributos['valor'];
            unset($atributos['valor']);
        }

        return $atributos;
    }
}
