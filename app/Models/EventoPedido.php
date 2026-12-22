<?php

namespace App\Models;

use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Evento inmutable de la línea temporal del pedido.
 *
 * @property int $id
 * @property int $pedido_id
 * @property string $tipo
 * @property string|null $dimension
 * @property string|null $estado_anterior
 * @property string|null $estado_nuevo
 * @property string $descripcion
 * @property array<string, mixed>|null $datos
 * @property int|null $usuario_id
 * @property Carbon $ocurrio_en
 */
class EventoPedido extends Model
{
    use RegistroFinanciero;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'eventos_pedido';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pedido_id' => 'integer',
            'datos' => 'array',
            'usuario_id' => 'integer',
            'ocurrio_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
