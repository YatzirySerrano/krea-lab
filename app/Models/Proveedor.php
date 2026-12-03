<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ProveedorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Proveedor de materiales y productos.
 *
 * @property int $id
 * @property string $nombre_comercial
 * @property string|null $razon_social
 * @property string|null $rfc
 * @property string|null $correo
 * @property string|null $telefono
 * @property string|null $sitio_web
 * @property string|null $direccion
 * @property string|null $condiciones_comerciales
 * @property int|null $dias_credito
 * @property string|null $notas
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Proveedor extends Model
{
    /** @use HasFactory<ProveedorFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'proveedores';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre_comercial', 'razon_social', 'rfc', 'correo', 'telefono', 'sitio_web', 'direccion', 'condiciones_comerciales', 'dias_credito', 'notas', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dias_credito' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ContactoProveedor, $this>
     */
    public function contactos(): HasMany
    {
        return $this->hasMany(ContactoProveedor::class, 'proveedor_id');
    }

    /**
     * @return HasMany<OrdenCompra, $this>
     */
    public function ordenesCompra(): HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'proveedor_id');
    }

    /**
     * @return BelongsToMany<ArticuloInventario, $this>
     */
    public function articulos(): BelongsToMany
    {
        return $this->belongsToMany(ArticuloInventario::class, 'articulo_proveedor')->withPivot(['sku_proveedor', 'costo_referencia', 'dias_entrega', 'es_preferido'])->withTimestamps();
    }
}
