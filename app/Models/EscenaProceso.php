<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\EscenaProcesoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Escena de la sección «proceso».
 *
 * @property int $id
 * @property string $palabra
 * @property string $frase
 * @property int|null $archivo_medio_id
 * @property int $orden
 * @property bool $visible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EscenaProceso extends Model
{
    /** @use HasFactory<EscenaProcesoFactory> */
    use Auditable, HasFactory;

    protected $table = 'escenas_proceso';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['palabra', 'frase', 'archivo_medio_id', 'orden', 'visible'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['orden' => 'integer', 'visible' => 'boolean'];
    }

    /**
     * @return BelongsTo<ArchivoMedio, $this>
     */
    public function medio(): BelongsTo
    {
        return $this->belongsTo(ArchivoMedio::class, 'archivo_medio_id');
    }
}
