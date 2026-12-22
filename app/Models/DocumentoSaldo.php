<?php

namespace App\Models;

use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Documento de saldo (CxC, CxP o préstamo). Solo cambian estado y saldo.
 *
 * @property int $id
 * @property string $folio
 * @property NaturalezaDocumento $naturaleza
 * @property string|null $origen_type
 * @property int|null $origen_id
 * @property string|null $contraparte_type
 * @property int|null $contraparte_id
 * @property int $categoria_financiera_id
 * @property int $periodo_financiero_id
 * @property string $concepto
 * @property string|null $referencia_externa
 * @property Carbon $fecha_documento
 * @property Carbon|null $fecha_vencimiento
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property int $saldo_centavos
 * @property EstadoDocumentoSaldo $estado
 * @property string|null $clave_idempotencia
 * @property int|null $revierte_a_id
 * @property string|null $motivo_cancelacion
 * @property int|null $cancelado_por
 * @property Carbon|null $cancelado_en
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DocumentoSaldo extends Model
{
    use RegistroFinanciero;

    protected $table = 'documentos_saldo';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['saldo_centavos', 'estado', 'motivo_cancelacion', 'cancelado_por', 'cancelado_en'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'naturaleza' => NaturalezaDocumento::class,
            'origen_id' => 'integer',
            'contraparte_id' => 'integer',
            'categoria_financiera_id' => 'integer',
            'periodo_financiero_id' => 'integer',
            'fecha_documento' => 'datetime',
            'fecha_vencimiento' => 'date',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'saldo_centavos' => 'integer',
            'estado' => EstadoDocumentoSaldo::class,
            'revierte_a_id' => 'integer',
            'cancelado_por' => 'integer',
            'cancelado_en' => 'datetime',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function origen(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function contraparte(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<CategoriaFinanciera, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaFinanciera::class, 'categoria_financiera_id');
    }

    /**
     * @return BelongsTo<PeriodoFinanciero, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    /**
     * @return HasMany<AplicacionPago, $this>
     */
    public function aplicaciones(): HasMany
    {
        return $this->hasMany(AplicacionPago::class, 'documento_saldo_id');
    }

    /**
     * @return HasOne<DocumentoSaldo, $this>
     */
    public function reversa(): HasOne
    {
        return $this->hasOne(DocumentoSaldo::class, 'revierte_a_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
