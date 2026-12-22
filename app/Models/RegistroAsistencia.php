<?php

namespace App\Models;

use App\Enums\OrigenAsistencia;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registro de asistencia: entrada y salida en UTC; `fecha` es el día comercial de la entrada.
 *
 * @property int $id
 * @property int $empleado_id
 * @property Carbon $fecha
 * @property Carbon $entrada_en
 * @property Carbon|null $salida_en
 * @property OrigenAsistencia $origen
 * @property string|null $notas
 * @property int|null $registrado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RegistroAsistencia extends Model
{
    use Auditable;

    protected $table = 'registros_asistencia';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'fecha', 'entrada_en', 'salida_en', 'origen', 'notas', 'registrado_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'entrada_en' => 'datetime',
            'salida_en' => 'datetime',
            'origen' => OrigenAsistencia::class,
        ];
    }

    /**
     * Minutos trabajados entre entrada y salida (null si sigue abierto).
     */
    public function minutosTrabajados(): ?int
    {
        return $this->salida_en === null ? null : (int) $this->entrada_en->diffInMinutes($this->salida_en);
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
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
