<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Zona de cobertura de un método de envío.
 *
 * @property int $id
 * @property int $metodo_envio_id
 * @property string $nombre
 * @property bool $cobertura_nacional
 * @property list<array{desde: string, hasta: string}>|null $rangos_codigo_postal
 * @property int $prioridad
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ZonaEnvio extends Model
{
    use Auditable;

    protected $table = 'zonas_envio';

    protected string $moduloAuditoria = 'tienda';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'cobertura_nacional', 'rangos_codigo_postal', 'prioridad', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metodo_envio_id' => 'integer',
            'cobertura_nacional' => 'boolean',
            'rangos_codigo_postal' => 'array',
            'prioridad' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * Comparación de cadenas de 5 dígitos: equivale a la numérica y conserva los ceros a la izquierda.
     */
    public function contiene(string $codigoPostal): bool
    {
        if ($this->cobertura_nacional) {
            return true;
        }

        foreach ($this->rangos_codigo_postal ?? [] as $rango) {
            if (strcmp($codigoPostal, $rango['desde']) >= 0 && strcmp($codigoPostal, $rango['hasta']) <= 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return BelongsTo<MetodoEnvio, $this>
     */
    public function metodo(): BelongsTo
    {
        return $this->belongsTo(MetodoEnvio::class, 'metodo_envio_id');
    }

    /**
     * @return HasMany<TarifaEnvio, $this>
     */
    public function tarifas(): HasMany
    {
        return $this->hasMany(TarifaEnvio::class, 'zona_envio_id');
    }
}
