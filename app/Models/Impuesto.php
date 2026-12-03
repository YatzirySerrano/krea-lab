<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ImpuestoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Impuesto configurable (tasa decimal, p. ej. 0.160000).
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property string $tipo
 * @property string $tasa
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Impuesto extends Model
{
    /** @use HasFactory<ImpuestoFactory> */
    use Auditable, HasFactory;

    protected $table = 'impuestos';

    protected string $moduloAuditoria = 'configuracion';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'tipo', 'tasa', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tasa' => 'decimal:6',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LineaOrdenCompra, $this>
     */
    public function lineasOrdenCompra(): HasMany
    {
        return $this->hasMany(LineaOrdenCompra::class, 'impuesto_id');
    }

    /**
     * @return HasMany<Producto, $this>
     */
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'impuesto_id');
    }
}
