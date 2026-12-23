<?php

namespace App\Models;

use App\Enums\ReglaPersonalizados;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Política de posventa del ERP (fila única). Un campo nulo significa «pendiente de configurar»: no se inventan
 * plazos ni condiciones.
 *
 * @property int $id
 * @property int|null $dias_ventana_devolucion
 * @property ReglaPersonalizados|null $regla_personalizados
 * @property int|null $dias_garantia
 * @property int|null $dias_vigencia_cotizacion
 * @property string|null $politica_devoluciones
 * @property string|null $politica_garantias
 * @property string|null $condiciones_cotizacion
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PoliticaPosventa extends Model
{
    use Auditable;

    protected $table = 'politicas_posventa';

    protected string $moduloAuditoria = 'posventa';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dias_ventana_devolucion', 'regla_personalizados', 'dias_garantia', 'dias_vigencia_cotizacion',
        'politica_devoluciones', 'politica_garantias', 'condiciones_cotizacion',
    ];

    /**
     * La política vigente; sin fila guardada devuelve una instancia vacía (todo pendiente).
     */
    public static function vigente(): self
    {
        return self::query()->orderBy('id')->first() ?? new self;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dias_ventana_devolucion' => 'integer',
            'regla_personalizados' => ReglaPersonalizados::class,
            'dias_garantia' => 'integer',
            'dias_vigencia_cotizacion' => 'integer',
            'actualizado_por' => 'integer',
        ];
    }
}
