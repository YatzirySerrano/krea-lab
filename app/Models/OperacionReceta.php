<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Operación del proceso. Minutos por lote; lotes = ⌈cantidad / unidades_por_lote⌉.
 * Sin `tipo_maquina_id` es una operación manual (solo mano de obra).
 *
 * @property int $id
 * @property int $version_receta_id
 * @property int $secuencia
 * @property string $nombre
 * @property int|null $tipo_maquina_id
 * @property int|null $maquina_id
 * @property string $minutos_maquina
 * @property string $unidades_por_lote
 * @property string $minutos_preparacion
 * @property string $minutos_mano_obra
 * @property string|null $notas
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OperacionReceta extends Model
{
    use Auditable;

    protected $table = 'operaciones_receta';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'version_receta_id', 'secuencia', 'nombre', 'tipo_maquina_id', 'maquina_id', 'minutos_maquina',
        'unidades_por_lote', 'minutos_preparacion', 'minutos_mano_obra', 'notas',
    ];

    protected static function booted(): void
    {
        $proteger = function (OperacionReceta $operacion): void {
            $version = VersionReceta::query()->find($operacion->version_receta_id);

            if ($version !== null && ! $version->esEditable()) {
                throw new LogicException('La versión de receta es inmutable; crea una versión nueva.');
            }
        };

        static::creating($proteger);
        static::updating($proteger);
        static::deleting($proteger);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secuencia' => 'integer',
            'minutos_maquina' => 'decimal:4',
            'unidades_por_lote' => 'decimal:4',
            'minutos_preparacion' => 'decimal:4',
            'minutos_mano_obra' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<VersionReceta, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(VersionReceta::class, 'version_receta_id');
    }

    /**
     * @return BelongsTo<TipoMaquina, $this>
     */
    public function tipoMaquina(): BelongsTo
    {
        return $this->belongsTo(TipoMaquina::class, 'tipo_maquina_id');
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }
}
