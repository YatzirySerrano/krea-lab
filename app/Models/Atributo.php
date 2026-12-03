<?php

namespace App\Models;

use App\Enums\TipoAtributo;
use App\Models\Concerns\Auditable;
use Database\Factories\AtributoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Atributo que define variantes.
 *
 * @property int $id
 * @property string $nombre
 * @property string $slug
 * @property TipoAtributo $tipo
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Atributo extends Model
{
    /** @use HasFactory<AtributoFactory> */
    use Auditable, HasFactory;

    protected $table = 'atributos';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'slug', 'tipo', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoAtributo::class,
            'orden' => 'integer',
        ];
    }

    /**
     * @return HasMany<ValorAtributo, $this>
     */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorAtributo::class, 'atributo_id');
    }
}
