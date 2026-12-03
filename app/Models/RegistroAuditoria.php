<?php

namespace App\Models;

use App\Models\Builders\ConsultaAuditoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Registro inmutable de la bitácora de auditoría.
 *
 * Inmutabilidad en tres capas: eventos del modelo, builder `ConsultaAuditoria` (operaciones masivas)
 * y triggers de base de datos (consultas directas). `usuario_id` no tiene llave foránea a propósito:
 * la bitácora sobrevive a las entidades y conserva `usuario_nombre` como evidencia.
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property string|null $usuario_nombre
 * @property string $accion
 * @property string $modulo
 * @property string|null $entidad_tipo
 * @property string|null $entidad_id
 * @property string|null $descripcion
 * @property array<string, mixed>|null $valores_anteriores
 * @property array<string, mixed>|null $valores_nuevos
 * @property array<string, mixed>|null $contexto
 * @property string|null $motivo
 * @property string|null $direccion_ip
 * @property string|null $agente_usuario
 * @property string|null $id_correlacion
 * @property string $origen
 * @property Carbon $created_at
 */
class RegistroAuditoria extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'registros_auditoria';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'usuario_id', 'usuario_nombre', 'accion', 'modulo', 'entidad_tipo', 'entidad_id', 'descripcion',
        'valores_anteriores', 'valores_nuevos', 'contexto', 'motivo', 'direccion_ip', 'agente_usuario',
        'id_correlacion', 'origen',
    ];

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public function newEloquentBuilder($query): ConsultaAuditoria
    {
        return new ConsultaAuditoria($query);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los registros de auditoría son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los registros de auditoría no se pueden eliminar desde la aplicación.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valores_anteriores' => 'array',
            'valores_nuevos' => 'array',
            'contexto' => 'array',
            'created_at' => 'datetime',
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
     * @param  Builder<RegistroAuditoria>  $query
     * @param  array{buscar?: string|null, modulo?: string|null, accion?: string|null, usuario_id?: int|string|null, desde?: string|null, hasta?: string|null}  $filtros
     * @return Builder<RegistroAuditoria>
     */
    public function scopeFiltrar(Builder $query, array $filtros, string $zonaHoraria): Builder
    {
        return $query
            ->when($filtros['modulo'] ?? null, fn (Builder $q, string $modulo) => $q->where('modulo', $modulo))
            ->when($filtros['accion'] ?? null, fn (Builder $q, string $accion) => $q->where('accion', $accion))
            ->when($filtros['usuario_id'] ?? null, fn (Builder $q, int|string $id) => $q->where('usuario_id', $id))
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $desde) => $q->where(
                'created_at', '>=', Carbon::parse($desde, $zonaHoraria)->startOfDay()->utc(),
            ))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $hasta) => $q->where(
                'created_at', '<=', Carbon::parse($hasta, $zonaHoraria)->endOfDay()->utc(),
            ))
            ->when($filtros['buscar'] ?? null, function (Builder $q, string $buscar): void {
                $q->where(function (Builder $q) use ($buscar): void {
                    $q->where('descripcion', 'like', "%{$buscar}%")
                        ->orWhere('usuario_nombre', 'like', "%{$buscar}%")
                        ->orWhere('entidad_id', $buscar)
                        ->orWhere('id_correlacion', $buscar);
                });
            });
    }
}
