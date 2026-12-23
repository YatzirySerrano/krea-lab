<?php

namespace App\Models;

use App\Enums\EstadoDevolucion;
use App\Enums\MotivoDevolucion;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionDevolucion;
use App\Models\Concerns\RegistroPosventa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Devolución de un cliente sobre una venta reconocida. Solo cambia de estado; nunca se borra.
 *
 * @property int $id
 * @property string $folio
 * @property int $venta_id
 * @property int $cliente_id
 * @property OrigenPosventa $origen
 * @property EstadoDevolucion $estado
 * @property MotivoDevolucion $motivo
 * @property string $descripcion
 * @property ResolucionDevolucion|null $resolucion_solicitada
 * @property ResolucionDevolucion|null $resolucion
 * @property int|null $nota_credito_id
 * @property int|null $reembolso_id
 * @property string|null $notas_internas
 * @property string|null $motivo_rechazo
 * @property string|null $motivo_cancelacion
 * @property int|null $solicitada_por
 * @property int|null $aprobada_por
 * @property Carbon|null $aprobada_en
 * @property int|null $rechazada_por
 * @property Carbon|null $rechazada_en
 * @property int|null $recibida_por
 * @property Carbon|null $recibida_en
 * @property int|null $resuelta_por
 * @property Carbon|null $resuelta_en
 * @property int|null $cancelada_por
 * @property Carbon|null $cancelada_en
 * @property string $clave_idempotencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Devolucion extends Model
{
    use RegistroPosventa;

    protected $table = 'devoluciones';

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
            'venta_id' => 'integer',
            'cliente_id' => 'integer',
            'origen' => OrigenPosventa::class,
            'estado' => EstadoDevolucion::class,
            'motivo' => MotivoDevolucion::class,
            'resolucion_solicitada' => ResolucionDevolucion::class,
            'resolucion' => ResolucionDevolucion::class,
            'nota_credito_id' => 'integer',
            'reembolso_id' => 'integer',
            'aprobada_en' => 'datetime',
            'rechazada_en' => 'datetime',
            'recibida_en' => 'datetime',
            'resuelta_en' => 'datetime',
            'cancelada_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<LineaDevolucion, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaDevolucion::class, 'devolucion_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<NotaCredito, $this>
     */
    public function notaCredito(): BelongsTo
    {
        return $this->belongsTo(NotaCredito::class, 'nota_credito_id');
    }

    /**
     * @return BelongsTo<Reembolso, $this>
     */
    public function reembolso(): BelongsTo
    {
        return $this->belongsTo(Reembolso::class, 'reembolso_id');
    }
}
