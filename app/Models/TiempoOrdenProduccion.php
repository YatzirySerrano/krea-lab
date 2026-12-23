<?php

namespace App\Models;

use App\Enums\TipoTiempoProduccion;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Tiempo real registrado en una OP (máquina o mano de obra). No se edita: solo se anula con motivo.
 *
 * @property int $id
 * @property int $orden_produccion_id
 * @property TipoTiempoProduccion $tipo
 * @property int|null $operacion_receta_id
 * @property int|null $maquina_id
 * @property int|null $empleado_id
 * @property int|null $registro_uso_maquina_id
 * @property int|null $actividad_empleado_id
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable $fin
 * @property string $minutos
 * @property string|null $notas
 * @property int|null $registrado_por
 * @property CarbonImmutable|null $anulado_en
 * @property int|null $anulado_por
 * @property string|null $motivo_anulacion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TiempoOrdenProduccion extends Model
{
    use Auditable;

    private const array COLUMNAS_ANULACION = ['anulado_en', 'anulado_por', 'motivo_anulacion', 'updated_at'];

    protected $table = 'tiempos_orden_produccion';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(function (TiempoOrdenProduccion $tiempo): void {
            if (array_diff(array_keys($tiempo->getDirty()), self::COLUMNAS_ANULACION) !== []) {
                throw new LogicException('Un tiempo registrado no se edita; anúlalo y registra otro.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Un tiempo registrado no se elimina; se anula.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoTiempoProduccion::class,
            'inicio' => 'datetime',
            'fin' => 'datetime',
            'minutos' => 'decimal:4',
            'anulado_en' => 'datetime',
        ];
    }

    /**
     * @param  Builder<TiempoOrdenProduccion>  $query
     * @return Builder<TiempoOrdenProduccion>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNull('anulado_en');
    }

    /**
     * @return BelongsTo<OrdenProduccion, $this>
     */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    /**
     * @return BelongsTo<OperacionReceta, $this>
     */
    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionReceta::class, 'operacion_receta_id');
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /**
     * @return BelongsTo<RegistroUsoMaquina, $this>
     */
    public function registroUso(): BelongsTo
    {
        return $this->belongsTo(RegistroUsoMaquina::class, 'registro_uso_maquina_id');
    }
}
