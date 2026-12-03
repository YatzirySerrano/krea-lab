<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contacto de un proveedor.
 *
 * @property int $id
 * @property int $proveedor_id
 * @property string $nombre
 * @property string|null $puesto
 * @property string|null $correo
 * @property string|null $telefono
 * @property bool $es_principal
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ContactoProveedor extends Model
{
    use Auditable;

    protected $table = 'contactos_proveedor';

    protected string $moduloAuditoria = 'compras';

    /**
     * @var list<string>
     */
    protected $fillable = ['proveedor_id', 'nombre', 'puesto', 'correo', 'telefono', 'es_principal'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Proveedor, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }
}
