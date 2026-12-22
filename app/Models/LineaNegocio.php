<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\LineaNegocioFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de negocio (impresión 3D, grabado láser…). Solo las publicadas, visibles y disponibles llegan al público.
 *
 * @property int $id
 * @property string $titulo
 * @property string $slug
 * @property string $resumen
 * @property string|null $descripcion
 * @property int|null $archivo_medio_id
 * @property int|null $pagina_contenido_id
 * @property int|null $categoria_producto_id
 * @property int|null $coleccion_id
 * @property int $orden
 * @property bool $visible
 * @property bool $disponible
 * @property bool $publicada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaNegocio extends Model
{
    /** @use HasFactory<LineaNegocioFactory> */
    use Auditable, HasFactory;

    protected $table = 'lineas_negocio';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['titulo', 'slug', 'resumen', 'descripcion', 'archivo_medio_id', 'pagina_contenido_id', 'categoria_producto_id', 'coleccion_id', 'orden', 'visible', 'disponible', 'publicada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'visible' => 'boolean',
            'disponible' => 'boolean',
            'publicada' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ArchivoMedio, $this>
     */
    public function medio(): BelongsTo
    {
        return $this->belongsTo(ArchivoMedio::class, 'archivo_medio_id');
    }

    /**
     * @return BelongsTo<PaginaContenido, $this>
     */
    public function pagina(): BelongsTo
    {
        return $this->belongsTo(PaginaContenido::class, 'pagina_contenido_id');
    }

    /**
     * @return BelongsTo<CategoriaProducto, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_producto_id');
    }

    /**
     * @return BelongsTo<Coleccion, $this>
     */
    public function coleccion(): BelongsTo
    {
        return $this->belongsTo(Coleccion::class, 'coleccion_id');
    }

    /**
     * Líneas que el público puede ver como disponibles.
     *
     * @param  Builder<LineaNegocio>  $query
     * @return Builder<LineaNegocio>
     */
    public function scopePublicas(Builder $query): Builder
    {
        return $query->where('publicada', true)->where('visible', true)->where('disponible', true);
    }
}
