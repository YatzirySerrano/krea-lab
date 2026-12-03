<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Valor seleccionable de una personalización.
 *
 * @property int $id
 * @property int $opcion_personalizacion_id
 * @property string $valor
 * @property string|null $color_hex
 * @property int $costo_adicional_centavos
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ValorOpcionPersonalizacion extends Model
{
    use Auditable;

    protected $table = 'valores_opcion_personalizacion';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['opcion_personalizacion_id', 'valor', 'color_hex', 'costo_adicional_centavos', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'costo_adicional_centavos' => 'integer',
            'orden' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<OpcionPersonalizacion, $this>
     */
    public function opcion(): BelongsTo
    {
        return $this->belongsTo(OpcionPersonalizacion::class, 'opcion_personalizacion_id');
    }
}
