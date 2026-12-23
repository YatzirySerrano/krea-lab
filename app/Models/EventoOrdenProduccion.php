<?php

namespace App\Models;

use App\Enums\EstadoOrdenProduccion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Transición de estado de una OP. Inmutable: solo se inserta.
 *
 * @property int $id
 * @property int $orden_produccion_id
 * @property EstadoOrdenProduccion|null $estado_anterior
 * @property EstadoOrdenProduccion $estado_nuevo
 * @property string|null $motivo
 * @property int|null $usuario_id
 * @property CarbonImmutable $ocurrio_en
 */
class EventoOrdenProduccion extends Model
{
    public $timestamps = false;

    protected $table = 'eventos_orden_produccion';

    /**
     * @var list<string>
     */
    protected $fillable = ['orden_produccion_id', 'estado_anterior', 'estado_nuevo', 'motivo', 'usuario_id', 'ocurrio_en'];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Los eventos de una orden de producción son inmutables.');
        });

        static::deleting(function (): void {
            throw new LogicException('Los eventos de una orden de producción son inmutables.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoOrdenProduccion::class,
            'estado_nuevo' => EstadoOrdenProduccion::class,
            'ocurrio_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OrdenProduccion, $this>
     */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
