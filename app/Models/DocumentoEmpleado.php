<?php

namespace App\Models;

use App\Enums\TipoDocumentoEmpleado;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Documento del expediente del empleado, en el disco privado `local` (nunca `public`).
 *
 * @property int $id
 * @property int $empleado_id
 * @property TipoDocumentoEmpleado $tipo
 * @property string $titulo
 * @property string $ruta
 * @property string $nombre_original
 * @property string $tipo_mime
 * @property int $tamano_bytes
 * @property string|null $notas
 * @property int|null $subido_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class DocumentoEmpleado extends Model
{
    use Auditable, SoftDeletes;

    public const string DISCO = 'local';

    protected $table = 'documentos_empleado';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'tipo', 'titulo', 'ruta', 'nombre_original', 'tipo_mime', 'tamano_bytes', 'notas', 'subido_por'];

    /**
     * @var list<string>
     */
    protected $hidden = ['ruta'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoDocumentoEmpleado::class,
            'tamano_bytes' => 'integer',
        ];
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
    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
