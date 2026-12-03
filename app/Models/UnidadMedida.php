<?php

namespace App\Models;

use App\Enums\MagnitudUnidad;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Unidad de medida con factor de conversión a la unidad base de su magnitud.
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property MagnitudUnidad $magnitud
 * @property string $factor_base
 * @property int $decimales
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UnidadMedida extends Model
{
    use Auditable;

    protected $table = 'unidades_medida';

    protected string $moduloAuditoria = 'configuracion';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'magnitud', 'factor_base', 'decimales', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'magnitud' => MagnitudUnidad::class,
            'factor_base' => 'decimal:6',
            'decimales' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ArticuloInventario, $this>
     */
    public function articulos(): HasMany
    {
        return $this->hasMany(ArticuloInventario::class, 'unidad_medida_id');
    }
}
