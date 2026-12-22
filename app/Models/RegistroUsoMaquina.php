<?php

namespace App\Models;

use App\Enums\FuenteUsoMaquina;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Registro de uso de máquina. Inmutable salvo la anulación (anulado_en, anulado_por, motivo_anulacion).
 * `origen` (polimórfico) apuntará a la orden de producción cuando `fuente = orden_produccion`.
 *
 * @property int $id
 * @property int $maquina_id
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable $fin
 * @property string $minutos
 * @property FuenteUsoMaquina $fuente
 * @property string|null $origen_type
 * @property int|null $origen_id
 * @property string|null $notas
 * @property int|null $registrado_por
 * @property CarbonImmutable|null $anulado_en
 * @property int|null $anulado_por
 * @property string|null $motivo_anulacion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class RegistroUsoMaquina extends Model
{
    use Auditable;

    protected $table = 'registros_uso_maquina';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['maquina_id', 'inicio', 'fin', 'minutos', 'fuente', 'origen_type', 'origen_id', 'notas', 'registrado_por'];

    protected static function booted(): void
    {
        static::updating(function (RegistroUsoMaquina $registro): void {
            $permitidos = ['anulado_en', 'anulado_por', 'motivo_anulacion', 'updated_at'];

            if (array_diff(array_keys($registro->getDirty()), $permitidos) !== [] || $registro->getOriginal('anulado_en') !== null) {
                throw new LogicException('Un registro de uso es inmutable; solo puede anularse una vez.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Un registro de uso no se elimina; se anula.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fin' => 'datetime',
            'minutos' => 'decimal:4',
            'fuente' => FuenteUsoMaquina::class,
            'anulado_en' => 'datetime',
        ];
    }

    /**
     * @param  Builder<RegistroUsoMaquina>  $query
     * @return Builder<RegistroUsoMaquina>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNull('anulado_en');
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function origen(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
