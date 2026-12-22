<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\AlmacenFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Almacén físico.
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property string|null $direccion
 * @property bool $es_predeterminado
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Almacen extends Model
{
    /** @use HasFactory<AlmacenFactory> */
    use Auditable, HasFactory;

    protected $table = 'almacenes';

    protected string $moduloAuditoria = 'inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'direccion', 'es_predeterminado', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_predeterminado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Existencia, $this>
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'almacen_id');
    }

    /**
     * @return HasMany<UbicacionAlmacen, $this>
     */
    public function ubicaciones(): HasMany
    {
        return $this->hasMany(UbicacionAlmacen::class, 'almacen_id');
    }

    /**
     * @return HasMany<MovimientoInventario, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'almacen_id');
    }

    /**
     * @param  Builder<Almacen>  $query
     * @return Builder<Almacen>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
