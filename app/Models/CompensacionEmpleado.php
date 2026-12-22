<?php

namespace App\Models;

use App\Enums\PeriodicidadPago;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\OcultaValoresEnAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registro del historial de sueldo base. No es nómina: no calcula ISR, IMSS ni timbra CFDI.
 * El importe nunca se escribe en la bitácora (aparece `[OCULTO]`).
 *
 * @property int $id
 * @property int $empleado_id
 * @property int $sueldo_base_centavos
 * @property PeriodicidadPago $periodicidad
 * @property Carbon $vigente_desde
 * @property Carbon|null $vigente_hasta
 * @property string|null $motivo
 * @property int|null $registrada_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CompensacionEmpleado extends Model
{
    use Auditable, OcultaValoresEnAuditoria {
        OcultaValoresEnAuditoria::atributosAuditables insteadof Auditable;
    }

    protected $table = 'compensaciones_empleado';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'sueldo_base_centavos', 'periodicidad', 'vigente_desde', 'vigente_hasta', 'motivo', 'registrada_por'];

    /**
     * El importe nunca viaja en una serialización genérica del modelo.
     *
     * @var list<string>
     */
    protected $hidden = ['sueldo_base_centavos'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sueldo_base_centavos' => 'integer',
            'periodicidad' => PeriodicidadPago::class,
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }

    /**
     * @return list<string>
     */
    protected function camposConValorOculto(): array
    {
        return ['sueldo_base_centavos'];
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }
}
