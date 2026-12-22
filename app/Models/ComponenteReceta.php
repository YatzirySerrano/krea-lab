<?php

namespace App\Models;

use App\Enums\TipoComponenteReceta;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Componente por unidad producida. Solo se modifica mientras su versión sea editable.
 *
 * @property int $id
 * @property int $version_receta_id
 * @property TipoComponenteReceta $tipo
 * @property int $articulo_inventario_id
 * @property string $cantidad
 * @property int $unidad_medida_id
 * @property string|null $merma_porcentaje
 * @property string|null $notas
 * @property int $orden
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ComponenteReceta extends Model
{
    use Auditable;

    protected $table = 'componentes_receta';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = ['version_receta_id', 'tipo', 'articulo_inventario_id', 'cantidad', 'unidad_medida_id', 'merma_porcentaje', 'notas', 'orden'];

    protected static function booted(): void
    {
        $proteger = function (ComponenteReceta $componente): void {
            $version = VersionReceta::query()->find($componente->version_receta_id);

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
            'tipo' => TipoComponenteReceta::class,
            'cantidad' => 'decimal:4',
            'merma_porcentaje' => 'decimal:6',
            'orden' => 'integer',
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
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsTo<UnidadMedida, $this>
     */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }
}
