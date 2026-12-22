<?php

namespace App\Models;

use App\Enums\TipoUbicacionAlmacen;
use App\Models\Concerns\Auditable;
use Database\Factories\UbicacionAlmacenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ubicación interna de un almacén (zona, estante, contenedor…). Código único dentro del almacén.
 *
 * @property int $id
 * @property int $almacen_id
 * @property string $codigo
 * @property string $nombre
 * @property TipoUbicacionAlmacen $tipo
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UbicacionAlmacen extends Model
{
    /** @use HasFactory<UbicacionAlmacenFactory> */
    use Auditable, HasFactory;

    protected $table = 'ubicaciones_almacen';

    protected string $moduloAuditoria = 'inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['almacen_id', 'codigo', 'nombre', 'tipo', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoUbicacionAlmacen::class,
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return HasMany<Existencia, $this>
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'ubicacion_almacen_id');
    }

    /**
     * @return HasMany<MovimientoInventario, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'ubicacion_almacen_id');
    }

    public function etiqueta(): string
    {
        return "{$this->codigo} — {$this->nombre}";
    }
}
