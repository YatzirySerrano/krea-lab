<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dirección de entrega de un cliente.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string|null $etiqueta
 * @property string $destinatario
 * @property string|null $telefono
 * @property string $calle
 * @property string $numero_exterior
 * @property string|null $numero_interior
 * @property string $colonia
 * @property string $municipio
 * @property string $estado
 * @property string $codigo_postal
 * @property string $pais
 * @property string|null $referencias
 * @property bool $es_predeterminada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DireccionCliente extends Model
{
    use Auditable;

    protected $table = 'direcciones_cliente';

    protected string $moduloAuditoria = 'comercial';

    /**
     * @var list<string>
     */
    protected $fillable = ['etiqueta', 'destinatario', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'municipio', 'estado', 'codigo_postal', 'pais', 'referencias', 'es_predeterminada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cliente_id' => 'integer',
            'es_predeterminada' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }
}
