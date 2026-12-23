<?php

namespace App\Models;

use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoMaquina;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\MaquinaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Máquina del taller. Nunca se elimina: se da de baja.
 *
 * Contrato para el bloque de órdenes de producción:
 * - `estaDisponible()` / `scopeDisponibles()`: solo una máquina `operativa` puede iniciar o reanudar una OP.
 *   Una máquina en mantenimiento, fuera de servicio o de baja no está disponible.
 * - El uso se registra exclusivamente con `App\Actions\Maquinaria\RegistrarUsoMaquina` (actualiza el horómetro
 *   y evalúa alertas preventivas).
 *
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property int $tipo_maquina_id
 * @property string|null $marca
 * @property string|null $modelo
 * @property string|null $numero_serie
 * @property CarbonImmutable|null $fecha_adquisicion
 * @property int|null $costo_adquisicion_centavos
 * @property int|null $valor_residual_centavos
 * @property string|null $vida_util_horas
 * @property CarbonImmutable|null $garantia_hasta
 * @property int|null $almacen_id
 * @property string|null $ubicacion
 * @property EstadoMaquina $estado
 * @property int|null $usuario_id
 * @property int|null $empleado_id
 * @property string $horometro_inicial_horas
 * @property string $horometro_horas
 * @property string|null $potencia_watts
 * @property string $factor_uso_potencia
 * @property string|null $costo_operativo_centavos_por_hora
 * @property string|null $notas
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Maquina extends Model
{
    /** @use HasFactory<MaquinaFactory> */
    use Auditable, HasFactory;

    protected $table = 'maquinas';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * `horometro_horas` y `estado` no son asignables masivamente: los cambian Actions dedicadas.
     *
     * @var list<string>
     */
    protected $fillable = [
        'codigo', 'nombre', 'tipo_maquina_id', 'marca', 'modelo', 'numero_serie', 'fecha_adquisicion',
        'costo_adquisicion_centavos', 'valor_residual_centavos', 'vida_util_horas', 'garantia_hasta',
        'almacen_id', 'ubicacion', 'usuario_id', 'empleado_id', 'horometro_inicial_horas', 'potencia_watts',
        'factor_uso_potencia', 'costo_operativo_centavos_por_hora', 'notas', 'creado_por',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoMaquina::class,
            'fecha_adquisicion' => 'date',
            'garantia_hasta' => 'date',
            'costo_adquisicion_centavos' => 'integer',
            'valor_residual_centavos' => 'integer',
            'vida_util_horas' => 'decimal:4',
            'horometro_inicial_horas' => 'decimal:4',
            'horometro_horas' => 'decimal:4',
            'potencia_watts' => 'decimal:4',
            'factor_uso_potencia' => 'decimal:6',
            'costo_operativo_centavos_por_hora' => 'decimal:6',
        ];
    }

    /**
     * Disponible para producción: solo en estado `operativa`.
     */
    public function estaDisponible(): bool
    {
        return $this->estado->permiteProduccion();
    }

    /**
     * @param  Builder<Maquina>  $query
     * @return Builder<Maquina>
     */
    public function scopeDisponibles(Builder $query): Builder
    {
        return $query->where('estado', EstadoMaquina::Operativa->value);
    }

    /**
     * @return BelongsTo<TipoMaquina, $this>
     */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoMaquina::class, 'tipo_maquina_id');
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Empleado responsable de la máquina en el taller.
     *
     * @return BelongsTo<Empleado, $this>
     */
    public function empleadoResponsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /**
     * @return HasMany<DocumentoMaquina, $this>
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoMaquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<RefaccionMaquina, $this>
     */
    public function refacciones(): HasMany
    {
        return $this->hasMany(RefaccionMaquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<RegistroUsoMaquina, $this>
     */
    public function usos(): HasMany
    {
        return $this->hasMany(RegistroUsoMaquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<PlanMantenimiento, $this>
     */
    public function planes(): HasMany
    {
        return $this->hasMany(PlanMantenimiento::class, 'maquina_id');
    }

    /**
     * @return HasMany<MantenimientoMaquina, $this>
     */
    public function mantenimientos(): HasMany
    {
        return $this->hasMany(MantenimientoMaquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<AlertaMantenimiento, $this>
     */
    public function alertas(): HasMany
    {
        return $this->hasMany(AlertaMantenimiento::class, 'maquina_id');
    }

    public function tieneMantenimientoEnProceso(): bool
    {
        return $this->mantenimientos()->where('estado', EstadoMantenimiento::EnProceso->value)->exists();
    }
}
