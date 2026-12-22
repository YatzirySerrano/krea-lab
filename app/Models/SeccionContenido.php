<?php

namespace App\Models;

use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use App\Models\Concerns\Auditable;
use Database\Factories\SeccionContenidoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sección (borrador) de una página. `datos` se guarda en snake_case ya validado por tipo.
 *
 * @property int $id
 * @property int $pagina_contenido_id
 * @property TipoSeccion $tipo
 * @property string $variante
 * @property string|null $ancla
 * @property SuperficieSeccion $superficie
 * @property array<string, bool> $efectos
 * @property array<string, mixed> $datos
 * @property int $orden
 * @property bool $visible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SeccionContenido extends Model
{
    /** @use HasFactory<SeccionContenidoFactory> */
    use Auditable, HasFactory;

    protected $table = 'secciones_contenido';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['pagina_contenido_id', 'tipo', 'variante', 'ancla', 'superficie', 'efectos', 'datos', 'orden', 'visible'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoSeccion::class,
            'superficie' => SuperficieSeccion::class,
            'efectos' => 'array',
            'datos' => 'array',
            'orden' => 'integer',
            'visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PaginaContenido, $this>
     */
    public function pagina(): BelongsTo
    {
        return $this->belongsTo(PaginaContenido::class, 'pagina_contenido_id');
    }
}
