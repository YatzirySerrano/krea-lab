<?php

namespace App\Models;

use App\Enums\TipoMetodoEnvio;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Método de envío administrado en el ERP.
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property TipoMetodoEnvio $tipo
 * @property string|null $descripcion
 * @property string|null $instrucciones
 * @property int|null $envio_gratis_desde_centavos
 * @property int|null $impuesto_id
 * @property bool $activo
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MetodoEnvio extends Model
{
    use Auditable;

    protected $table = 'metodos_envio';

    protected string $moduloAuditoria = 'tienda';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'tipo', 'descripcion', 'instrucciones', 'envio_gratis_desde_centavos', 'impuesto_id', 'activo', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMetodoEnvio::class,
            'envio_gratis_desde_centavos' => 'integer',
            'impuesto_id' => 'integer',
            'activo' => 'boolean',
            'orden' => 'integer',
        ];
    }

    /**
     * @return HasMany<ZonaEnvio, $this>
     */
    public function zonas(): HasMany
    {
        return $this->hasMany(ZonaEnvio::class, 'metodo_envio_id');
    }

    /**
     * @return BelongsTo<Impuesto, $this>
     */
    public function impuesto(): BelongsTo
    {
        return $this->belongsTo(Impuesto::class, 'impuesto_id');
    }
}
