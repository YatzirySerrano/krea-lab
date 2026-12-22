<?php

namespace App\Models;

use App\Enums\SeccionFlujo;
use App\Enums\TipoResultado;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Categoría financiera con tipo de resultado y sección de flujo.
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property TipoResultado $tipo_resultado
 * @property SeccionFlujo $seccion_flujo
 * @property int|null $padre_id
 * @property bool $activa
 * @property bool $es_sistema
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CategoriaFinanciera extends Model
{
    use Auditable;

    protected $table = 'categorias_financieras';

    protected string $moduloAuditoria = 'finanzas';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'tipo_resultado', 'seccion_flujo', 'padre_id', 'activa'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_resultado' => TipoResultado::class,
            'seccion_flujo' => SeccionFlujo::class,
            'padre_id' => 'integer',
            'activa' => 'boolean',
            'es_sistema' => 'boolean',
        ];
    }

    /**
     * Categoría técnica de sistema sembrada por `FinanzasSeeder` (p. ej. `anticipos_clientes`).
     */
    public static function sistema(string $clave): self
    {
        $categoria = self::query()->where('clave', $clave)->first();

        if ($categoria === null) {
            throw new LogicException("Falta la categoría financiera de sistema «{$clave}». Ejecuta los seeders esenciales.");
        }

        return $categoria;
    }

    /**
     * @return BelongsTo<CategoriaFinanciera, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(CategoriaFinanciera::class, 'padre_id');
    }
}
