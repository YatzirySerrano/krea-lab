<?php

namespace App\Models;

use App\Enums\TipoMultimedia;
use App\Models\Concerns\Auditable;
use Database\Factories\ArchivoMedioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Imagen o video de la biblioteca de medios del CMS.
 *
 * `ruta` es la versión pública principal (WebP más ancha o video); `variantes` lista los anchos WebP generados.
 *
 * @property int $id
 * @property TipoMultimedia $tipo
 * @property string $nombre_original
 * @property string $mime
 * @property int $tamano_bytes
 * @property string $ruta
 * @property string|null $ruta_original
 * @property list<array{ancho: int, ruta: string}>|null $variantes
 * @property string|null $ruta_poster
 * @property int|null $ancho
 * @property int|null $alto
 * @property string|null $texto_alternativo
 * @property bool $es_decorativa
 * @property int $foco_x
 * @property int $foco_y
 * @property string|null $credito
 * @property string|null $licencia
 * @property int|null $subido_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ArchivoMedio extends Model
{
    /** @use HasFactory<ArchivoMedioFactory> */
    use Auditable, HasFactory;

    protected $table = 'archivos_medios';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['texto_alternativo', 'es_decorativa', 'foco_x', 'foco_y', 'credito', 'licencia'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMultimedia::class,
            'tamano_bytes' => 'integer',
            'variantes' => 'array',
            'ancho' => 'integer',
            'alto' => 'integer',
            'es_decorativa' => 'boolean',
            'foco_x' => 'integer',
            'foco_y' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return ['variantes', 'ruta_original'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
