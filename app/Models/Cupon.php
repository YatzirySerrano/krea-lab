<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\CuponFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Código de cupón de una promoción. El código se guarda en mayúsculas.
 *
 * @property int $id
 * @property int $promocion_id
 * @property string $codigo
 * @property int|null $limite_usos
 * @property int|null $limite_usos_por_cliente
 * @property bool $activo
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Cupon extends Model
{
    /** @use HasFactory<CuponFactory> */
    use Auditable, HasFactory;

    protected $table = 'cupones';

    protected string $moduloAuditoria = 'punto_venta';

    /**
     * @var list<string>
     */
    protected $fillable = ['promocion_id', 'codigo', 'limite_usos', 'limite_usos_por_cliente', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'promocion_id' => 'integer',
            'limite_usos' => 'integer',
            'limite_usos_por_cliente' => 'integer',
            'activo' => 'boolean',
            'creado_por' => 'integer',
        ];
    }

    public static function normalizarCodigo(string $codigo): string
    {
        return mb_strtoupper(trim($codigo));
    }

    /**
     * @return BelongsTo<Promocion, $this>
     */
    public function promocion(): BelongsTo
    {
        return $this->belongsTo(Promocion::class, 'promocion_id');
    }

    /**
     * @return HasMany<UsoCupon, $this>
     */
    public function usos(): HasMany
    {
        return $this->hasMany(UsoCupon::class, 'cupon_id');
    }
}
