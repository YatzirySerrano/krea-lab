<?php

namespace App\Models;

use App\Enums\TipoRefaccion;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Refacción o accesorio de una máquina, opcionalmente ligado a un artículo de inventario.
 *
 * @property int $id
 * @property int $maquina_id
 * @property TipoRefaccion $tipo
 * @property string $nombre
 * @property string|null $numero_parte
 * @property int|null $articulo_inventario_id
 * @property string|null $notas
 * @property bool $activo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class RefaccionMaquina extends Model
{
    use Auditable;

    protected $table = 'refacciones_maquina';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['maquina_id', 'tipo', 'nombre', 'numero_parte', 'articulo_inventario_id', 'notas', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tipo' => TipoRefaccion::class, 'activo' => 'boolean'];
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }
}
