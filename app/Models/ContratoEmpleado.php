<?php

namespace App\Models;

use App\Enums\TipoContratoEmpleado;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contrato del empleado. El archivo opcional vive en el disco privado `local` y se descarga con permiso de documentos.
 *
 * @property int $id
 * @property int $empleado_id
 * @property TipoContratoEmpleado $tipo
 * @property Carbon $fecha_inicio
 * @property Carbon|null $fecha_fin
 * @property string|null $notas
 * @property string|null $archivo_ruta
 * @property string|null $archivo_nombre_original
 * @property string|null $archivo_tipo_mime
 * @property int|null $archivo_tamano_bytes
 * @property int|null $registrado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ContratoEmpleado extends Model
{
    use Auditable;

    protected $table = 'contratos_empleado';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'tipo', 'fecha_inicio', 'fecha_fin', 'notas', 'registrado_por'];

    /**
     * La ruta interna del archivo no se expone.
     *
     * @var list<string>
     */
    protected $hidden = ['archivo_ruta'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoContratoEmpleado::class,
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'archivo_tamano_bytes' => 'integer',
        ];
    }

    public function tieneArchivo(): bool
    {
        return $this->archivo_ruta !== null;
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }
}
