<?php

namespace App\Models;

use App\Enums\TipoCuentaFinanciera;
use App\Models\Concerns\Auditable;
use Database\Factories\CuentaFinancieraFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cuenta de dinero (caja, banco, pasarela, tarjeta). Saldo = inicial + Σ movimientos.
 *
 * @property int $id
 * @property string $nombre
 * @property TipoCuentaFinanciera $tipo
 * @property string $moneda
 * @property string|null $banco
 * @property string|null $ultimos_digitos
 * @property int $saldo_inicial_centavos
 * @property Carbon $fecha_saldo_inicial
 * @property bool $activa
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CuentaFinanciera extends Model
{
    /** @use HasFactory<CuentaFinancieraFactory> */
    use Auditable, HasFactory;

    protected $table = 'cuentas_financieras';

    protected string $moduloAuditoria = 'finanzas';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'tipo', 'banco', 'ultimos_digitos', 'saldo_inicial_centavos', 'fecha_saldo_inicial', 'activa'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoCuentaFinanciera::class,
            'saldo_inicial_centavos' => 'integer',
            'fecha_saldo_inicial' => 'date',
            'activa' => 'boolean',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return HasMany<MovimientoFinanciero, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoFinanciero::class, 'cuenta_financiera_id');
    }
}
