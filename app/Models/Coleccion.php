<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ColeccionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Colección comercial curada.
 *
 * @property int $id
 * @property string $nombre
 * @property string $slug
 * @property string|null $descripcion
 * @property string|null $imagen_ruta
 * @property int $orden
 * @property bool $visible
 * @property bool $destacada
 * @property string|null $seo_titulo
 * @property string|null $seo_descripcion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Coleccion extends Model
{
    /** @use HasFactory<ColeccionFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'colecciones';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'slug', 'descripcion', 'imagen_ruta', 'orden', 'visible', 'destacada', 'seo_titulo', 'seo_descripcion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'visible' => 'boolean',
            'destacada' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Producto, $this>
     */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'producto_coleccion')->withPivot('orden');
    }
}
