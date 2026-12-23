<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Evento inmutable de la línea de tiempo de una devolución, reclamación de garantía o cotización.
 *
 * @property int $id
 * @property string $entidad_type
 * @property int $entidad_id
 * @property string $tipo
 * @property string|null $estado_anterior
 * @property string|null $estado_nuevo
 * @property string $descripcion
 * @property bool $visible_cliente
 * @property array<string, mixed>|null $datos
 * @property int|null $usuario_id
 * @property string|null $ip
 * @property Carbon $ocurrio_en
 */
class EventoPosventa extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'eventos_posventa';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de posventa son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de posventa son inmutables.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entidad_id' => 'integer',
            'visible_cliente' => 'boolean',
            'datos' => 'array',
            'usuario_id' => 'integer',
            'ocurrio_en' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function entidad(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
