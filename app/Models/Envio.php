<?php

namespace App\Models;

use App\Enums\EstadoEnvio;
use App\Enums\TipoMetodoEnvio;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Envío de un pedido de la tienda.
 *
 * @property int $id
 * @property int $pedido_id
 * @property int $metodo_envio_id
 * @property TipoMetodoEnvio $tipo
 * @property string $nombre_metodo
 * @property int $costo_centavos
 * @property bool $envio_gratis
 * @property int|null $dias_entrega_minimo
 * @property int|null $dias_entrega_maximo
 * @property EstadoEnvio $estado
 * @property string|null $paqueteria
 * @property string|null $numero_guia
 * @property string|null $url_rastreo
 * @property Carbon|null $enviado_en
 * @property Carbon|null $entregado_en
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Envio extends Model
{
    use Auditable;

    protected $table = 'envios';

    protected string $moduloAuditoria = 'tienda';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pedido_id' => 'integer',
            'metodo_envio_id' => 'integer',
            'tipo' => TipoMetodoEnvio::class,
            'costo_centavos' => 'integer',
            'envio_gratis' => 'boolean',
            'dias_entrega_minimo' => 'integer',
            'dias_entrega_maximo' => 'integer',
            'estado' => EstadoEnvio::class,
            'enviado_en' => 'datetime',
            'entregado_en' => 'datetime',
            'actualizado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<MetodoEnvio, $this>
     */
    public function metodo(): BelongsTo
    {
        return $this->belongsTo(MetodoEnvio::class, 'metodo_envio_id');
    }
}
