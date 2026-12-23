<?php

namespace App\Models;

use App\Enums\EstadoCarrito;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Carrito de compra (invitado o usuario). Sin precios guardados.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $usuario_id
 * @property EstadoCarrito $estado
 * @property int|null $pedido_id
 * @property string|null $codigo_cupon
 * @property Carbon|null $ultima_actividad_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Carrito extends Model
{
    protected $table = 'carritos';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'estado' => EstadoCarrito::class,
            'pedido_id' => 'integer',
            'ultima_actividad_en' => 'datetime',
        ];
    }

    /**
     * @return HasMany<LineaCarrito, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaCarrito::class, 'carrito_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }
}
