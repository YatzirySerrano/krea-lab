<?php

namespace App\Models;

use App\Enums\TipoPersona;
use App\Models\Concerns\Auditable;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cliente (persona o empresa). Puede existir sin cuenta de usuario (punto de venta, invitado).
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property TipoPersona $tipo_persona
 * @property string $nombre
 * @property string|null $correo
 * @property string|null $telefono
 * @property string|null $rfc
 * @property string|null $razon_social
 * @property string|null $regimen_fiscal
 * @property string|null $codigo_postal_fiscal
 * @property string|null $uso_cfdi
 * @property string|null $notas
 * @property bool $activo
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use Auditable, HasFactory;

    protected $table = 'clientes';

    protected string $moduloAuditoria = 'comercial';

    /**
     * @var list<string>
     */
    protected $fillable = ['tipo_persona', 'nombre', 'correo', 'telefono', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal_fiscal', 'uso_cfdi', 'notas', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'tipo_persona' => TipoPersona::class,
            'activo' => 'boolean',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return HasMany<DireccionCliente, $this>
     */
    public function direcciones(): HasMany
    {
        return $this->hasMany(DireccionCliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'cliente_id');
    }

    /**
     * @return HasMany<Venta, $this>
     */
    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'cliente_id');
    }
}
