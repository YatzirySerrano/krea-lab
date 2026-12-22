<?php

namespace App\Actions\Finanzas;

use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\TipoMovimientoFinanciero;
use App\Enums\TipoPago;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registra un pago (entrada o salida de dinero) y su único movimiento financiero en una transacción.
 *
 * Idempotencia: `clave_idempotencia` única. Si la clave ya existe se devuelve el pago original (y se rechaza si
 * los datos esenciales difieren). El llamador decide si el pago queda "por aplicar" (`saldo_no_aplicado` = monto)
 * o no (0): solo cobros a clientes y pagos a proveedores pueden conservar saldo no aplicado (§2.3).
 * Los pagos que se aplican a documentos lo hacen después con `AplicarPago` dentro de la misma transacción.
 */
class RegistrarPago
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly RegistrarMovimientoFinanciero $movimientos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  bool|null  $porAplicar  null = según el tipo (`admiteSaldoNoAplicado`).
     *
     * @throws ValidationException
     */
    public function ejecutar(
        TipoPago $tipo,
        DireccionPago $direccion,
        CuentaFinanciera $cuenta,
        MetodoPago $metodo,
        int $montoCentavos,
        CarbonInterface $fecha,
        string $claveIdempotencia,
        CategoriaFinanciera $categoria,
        ?User $usuario = null,
        ?Pedido $pedido = null,
        ?Model $contraparte = null,
        ?IntentoPago $intentoPago = null,
        ?string $referencia = null,
        ?string $notas = null,
        ?bool $porAplicar = null,
    ): Pago {
        $existente = $this->existente($claveIdempotencia, $tipo, $direccion, $montoCentavos);

        if ($existente !== null) {
            return $existente;
        }

        $this->validar($tipo, $direccion, $cuenta, $montoCentavos);

        try {
            return DB::transaction(function () use ($tipo, $direccion, $cuenta, $metodo, $montoCentavos, $fecha, $claveIdempotencia, $categoria, $usuario, $pedido, $contraparte, $intentoPago, $referencia, $notas, $porAplicar): Pago {
                $periodo = $this->periodos->ejecutar($fecha, 'fecha_pago');
                $porAplicar ??= $tipo->admiteSaldoNoAplicado();

                $pago = Pago::query()->forceCreate([
                    'folio' => $this->folios->siguiente('pago'),
                    'uuid' => (string) Str::uuid(),
                    'direccion' => $direccion,
                    'tipo' => $tipo,
                    'cuenta_financiera_id' => $cuenta->id,
                    'metodo' => $metodo,
                    'monto_centavos' => $montoCentavos,
                    'saldo_no_aplicado_centavos' => $porAplicar ? $montoCentavos : 0,
                    'fecha_pago' => $fecha,
                    'pedido_id' => $pedido?->id,
                    'contraparte_type' => $contraparte?->getMorphClass(),
                    'contraparte_id' => $contraparte?->getKey(),
                    'intento_pago_id' => $intentoPago?->id,
                    'categoria_financiera_id' => $categoria->id,
                    'referencia' => $referencia,
                    'notas' => $notas,
                    'clave_idempotencia' => $claveIdempotencia,
                    'periodo_financiero_id' => $periodo->id,
                    'estado' => EstadoPago::Registrado,
                    'creado_por' => $usuario?->id,
                ]);

                $this->movimientos->ejecutar(
                    $pago, $cuenta,
                    $direccion === DireccionPago::Entrada ? TipoMovimientoFinanciero::Entrada : TipoMovimientoFinanciero::Salida,
                    $montoCentavos, $fecha, $categoria, $periodo, usuario: $usuario,
                );

                $this->auditoria->registrar(
                    accion: 'registrar_pago',
                    modulo: 'finanzas',
                    entidad: $pago,
                    valoresNuevos: [
                        'folio' => $pago->folio, 'tipo' => $tipo->value, 'direccion' => $direccion->value,
                        'monto_centavos' => $montoCentavos, 'cuenta_financiera_id' => $cuenta->id,
                        'pedido_id' => $pedido?->id,
                    ],
                    descripcion: "{$tipo->etiqueta()} {$pago->folio}",
                    usuario: $usuario,
                );

                return $pago;
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            // Solicitud concurrente con la misma clave: gana la primera y esta devuelve el pago ya registrado.
            return $this->existente($claveIdempotencia, $tipo, $direccion, $montoCentavos) ?? throw $excepcion;
        }
    }

    private function existente(string $clave, TipoPago $tipo, DireccionPago $direccion, int $monto): ?Pago
    {
        $pago = Pago::query()->where('clave_idempotencia', $clave)->first();

        if ($pago === null) {
            return null;
        }

        if ($pago->tipo !== $tipo || $pago->direccion !== $direccion || $pago->monto_centavos !== $monto) {
            throw ValidationException::withMessages([
                'clave_idempotencia' => 'La clave de idempotencia ya se usó para un pago con datos distintos.',
            ]);
        }

        return $pago;
    }

    private function validar(TipoPago $tipo, DireccionPago $direccion, CuentaFinanciera $cuenta, int $monto): void
    {
        if ($monto <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto debe ser mayor que cero.']);
        }

        if (! $cuenta->activa) {
            throw ValidationException::withMessages(['cuenta_financiera_id' => 'La cuenta está inactiva.']);
        }

        $permitida = $tipo->direccionPermitida();

        if ($permitida !== null && $permitida !== $direccion) {
            throw ValidationException::withMessages(['direccion' => "Un pago de tipo «{$tipo->etiqueta()}» debe ser de {$permitida->etiqueta()}."]);
        }
    }
}
