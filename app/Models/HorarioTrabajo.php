<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Horario de trabajo administrable. `dias` contiene un elemento por día laborable con hora de entrada y salida
 * (hora local comercial, HH:MM).
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property list<array{dia: int, entrada: string, salida: string}> $dias
 * @property int $minutos_tolerancia
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class HorarioTrabajo extends Model
{
    use Auditable;

    /**
     * Nombres de los días (1 = lunes … 7 = domingo, ISO-8601).
     *
     * @var array<int, string>
     */
    public const array NOMBRES_DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    protected $table = 'horarios_trabajo';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'descripcion', 'dias', 'minutos_tolerancia', 'activo'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['activo' => true, 'minutos_tolerancia' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dias' => 'array',
            'minutos_tolerancia' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * Resumen legible, p. ej. «Lunes 09:00–18:00 · Martes 09:00–18:00».
     */
    public function resumen(): string
    {
        return collect($this->dias)
            ->sortBy('dia')
            ->map(fn (array $dia): string => (self::NOMBRES_DIAS[$dia['dia']] ?? '?')." {$dia['entrada']}–{$dia['salida']}")
            ->implode(' · ');
    }

    /**
     * @return HasMany<Empleado, $this>
     */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class, 'horario_trabajo_id');
    }
}
