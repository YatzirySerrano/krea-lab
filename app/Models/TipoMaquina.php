<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\TipoMaquinaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tipo de máquina administrable. Catálogo: se desactiva en lugar de eliminarse.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TipoMaquina extends Model
{
    /** @use HasFactory<TipoMaquinaFactory> */
    use Auditable, HasFactory;

    protected $table = 'tipos_maquina';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['clave', 'nombre', 'descripcion', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * @return HasMany<Maquina, $this>
     */
    public function maquinas(): HasMany
    {
        return $this->hasMany(Maquina::class, 'tipo_maquina_id');
    }
}
