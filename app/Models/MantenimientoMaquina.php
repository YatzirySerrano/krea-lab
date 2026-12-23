<?php

namespace App\Models;

use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoMaquina;
use App\Enums\TipoMantenimiento;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Mantenimiento preventivo o correctivo (las incidencias son correctivos con `es_incidencia`).
 * Se cancela por estado; nunca se elimina.
 *
 * @property int $id
 * @property int $maquina_id
 * @property int|null $plan_mantenimiento_id
 * @property TipoMantenimiento $tipo
 * @property EstadoMantenimiento $estado
 * @property bool $es_incidencia
 * @property string $titulo
 * @property string|null $descripcion
 * @property CarbonImmutable|null $programado_para
 * @property CarbonImmutable|null $inicio
 * @property CarbonImmutable|null $fin
 * @property string|null $horometro_horas
 * @property int $costo_refacciones_centavos
 * @property int $costo_servicio_centavos
 * @property string|null $proveedor_servicio
 * @property string|null $refacciones_usadas
 * @property string|null $notas
 * @property EstadoMaquina|null $estado_maquina_anterior
 * @property string|null $motivo_cancelacion
 * @property int|null $documento_saldo_id
 * @property int|null $creado_por
 * @property int|null $completado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class MantenimientoMaquina extends Model
{
    use Auditable;

    protected $table = 'mantenimientos_maquina';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'maquina_id', 'plan_mantenimiento_id', 'tipo', 'es_incidencia', 'titulo', 'descripcion', 'programado_para',
        'costo_refacciones_centavos', 'costo_servicio_centavos', 'proveedor_servicio', 'refacciones_usadas', 'notas', 'creado_por',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new LogicException('Un mantenimiento no se elimina; se cancela.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMantenimiento::class,
            'estado' => EstadoMantenimiento::class,
            'estado_maquina_anterior' => EstadoMaquina::class,
            'es_incidencia' => 'boolean',
            'programado_para' => 'date',
            'inicio' => 'datetime',
            'fin' => 'datetime',
            'horometro_horas' => 'decimal:4',
            'costo_refacciones_centavos' => 'integer',
            'costo_servicio_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return BelongsTo<PlanMantenimiento, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanMantenimiento::class, 'plan_mantenimiento_id');
    }

    /**
     * Documento por pagar del costo de servicio (gasto real en finanzas).
     *
     * @return BelongsTo<DocumentoSaldo, $this>
     */
    public function documentoSaldo(): BelongsTo
    {
        return $this->belongsTo(DocumentoSaldo::class, 'documento_saldo_id');
    }
}
