<?php

namespace App\Models;

use App\Enums\EstadoEmpleado;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\OcultaValoresEnAuditoria;
use Database\Factories\EmpleadoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Empleado de KREA LAB. Los datos personales sensibles se cifran en reposo y solo se exponen con
 * `personal.datos_sensibles.consultar`; en la bitácora su valor aparece como `[OCULTO]`.
 *
 * @property int $id
 * @property string $numero_empleado
 * @property string $nombres
 * @property string $apellidos
 * @property string|null $correo_laboral
 * @property string|null $telefono_laboral
 * @property int|null $usuario_id
 * @property int|null $departamento_id
 * @property int|null $puesto_id
 * @property int|null $jefe_id
 * @property int|null $horario_trabajo_id
 * @property Carbon $fecha_ingreso
 * @property Carbon|null $fecha_baja
 * @property string|null $motivo_baja
 * @property EstadoEmpleado $estado
 * @property string|null $curp
 * @property string|null $rfc
 * @property string|null $nss
 * @property string|null $fecha_nacimiento
 * @property string|null $domicilio
 * @property string|null $contacto_emergencia_nombre
 * @property string|null $contacto_emergencia_telefono
 * @property string|null $contacto_emergencia_parentesco
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $nombre_completo
 */
class Empleado extends Model
{
    /** @use HasFactory<EmpleadoFactory> */
    use Auditable, HasFactory, OcultaValoresEnAuditoria {
        OcultaValoresEnAuditoria::atributosAuditables insteadof Auditable;
    }

    /**
     * Datos personales cifrados. Nunca se serializan sin el permiso de datos sensibles.
     *
     * @var list<string>
     */
    public const array CAMPOS_SENSIBLES = [
        'curp', 'rfc', 'nss', 'fecha_nacimiento', 'domicilio',
        'contacto_emergencia_nombre', 'contacto_emergencia_telefono', 'contacto_emergencia_parentesco',
    ];

    protected $table = 'empleados';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'numero_empleado', 'nombres', 'apellidos', 'correo_laboral', 'telefono_laboral', 'usuario_id',
        'departamento_id', 'puesto_id', 'jefe_id', 'horario_trabajo_id', 'fecha_ingreso',
        ...self::CAMPOS_SENSIBLES,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = self::CAMPOS_SENSIBLES;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'date',
            'fecha_baja' => 'date',
            'estado' => EstadoEmpleado::class,
            ...array_fill_keys(self::CAMPOS_SENSIBLES, 'encrypted'),
        ];
    }

    /**
     * Los campos sensibles están en `$hidden`; se registran en la bitácora con valor oculto en vez de omitirse.
     *
     * @return list<string>
     */
    protected function camposConValorOculto(): array
    {
        return self::CAMPOS_SENSIBLES;
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombres} {$this->apellidos}");
    }

    public function estaActivo(): bool
    {
        return $this->estado === EstadoEmpleado::Activo;
    }

    /**
     * @param  Builder<Empleado>  $query
     * @return Builder<Empleado>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('estado', EstadoEmpleado::Activo->value);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Departamento, $this>
     */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    /**
     * @return BelongsTo<Puesto, $this>
     */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_id');
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function jefe(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'jefe_id');
    }

    /**
     * @return HasMany<Empleado, $this>
     */
    public function subordinados(): HasMany
    {
        return $this->hasMany(Empleado::class, 'jefe_id');
    }

    /**
     * @return BelongsTo<HorarioTrabajo, $this>
     */
    public function horario(): BelongsTo
    {
        return $this->belongsTo(HorarioTrabajo::class, 'horario_trabajo_id');
    }

    /**
     * @return HasMany<ContratoEmpleado, $this>
     */
    public function contratos(): HasMany
    {
        return $this->hasMany(ContratoEmpleado::class, 'empleado_id');
    }

    /**
     * @return HasMany<DocumentoEmpleado, $this>
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoEmpleado::class, 'empleado_id');
    }

    /**
     * @return HasMany<IncidenciaEmpleado, $this>
     */
    public function incidencias(): HasMany
    {
        return $this->hasMany(IncidenciaEmpleado::class, 'empleado_id');
    }

    /**
     * @return HasMany<RegistroAsistencia, $this>
     */
    public function registrosAsistencia(): HasMany
    {
        return $this->hasMany(RegistroAsistencia::class, 'empleado_id');
    }

    /**
     * @return HasMany<SolicitudAusencia, $this>
     */
    public function solicitudesAusencia(): HasMany
    {
        return $this->hasMany(SolicitudAusencia::class, 'empleado_id');
    }

    /**
     * @return HasMany<CompensacionEmpleado, $this>
     */
    public function compensaciones(): HasMany
    {
        return $this->hasMany(CompensacionEmpleado::class, 'empleado_id');
    }

    /**
     * Compensación sin fecha de cierre (la vigente).
     *
     * @return HasOne<CompensacionEmpleado, $this>
     */
    public function compensacionVigente(): HasOne
    {
        return $this->hasOne(CompensacionEmpleado::class, 'empleado_id')->whereNull('vigente_hasta')->latestOfMany('vigente_desde');
    }

    /**
     * @return HasMany<ActividadEmpleado, $this>
     */
    public function actividades(): HasMany
    {
        return $this->hasMany(ActividadEmpleado::class, 'empleado_id');
    }
}
