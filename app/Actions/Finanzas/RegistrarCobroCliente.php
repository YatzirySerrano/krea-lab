<?php

namespace App\Actions\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\ActualizarEstadoPagoPedido;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Enums\DireccionPago;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobro a cliente (efectivo, transferencia, tarjeta o pasarela). Contrato para el checkout, Openpay y el POS.
 *
 * - Antes de la entrega el cobro es **anticipo**: queda con saldo no aplicado (pasivo) y categoría
 *   `anticipos_clientes`; no crea venta ni documento (§4).
 * - Si el pedido (o el documento indicado) ya tiene saldo por cobrar, se aplica en la misma transacción en orden
 *   de `fecha_documento`; el excedente queda como saldo a favor. El movimiento toma la categoría del documento.
 * - Idempotente por `clave_idempotencia` (p. ej. `openpay:{intento_pago.uuid}`) e `intento_pago_id` único:
 *   reintentar nunca crea un segundo cobro ni vuelve a aplicar.
 */
class RegistrarCobroCliente
{
    public function __construct(
        private readonly RegistrarPago $pagos,
        private readonly AplicarPago $aplicar,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
        private readonly RegistrarEventoPedido $eventos,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(
        CuentaFinanciera $cuenta,
        MetodoPago $metodo,
        int $montoCentavos,
        CarbonInterface $fecha,
        string $claveIdempotencia,
        ?User $usuario = null,
        ?Pedido $pedido = null,
        ?Cliente $cliente = null,
        ?DocumentoSaldo $documento = null,
        ?IntentoPago $intentoPago = null,
        ?string $referencia = null,
        ?string $notas = null,
    ): Pago {
        if ($intentoPago !== null && ($existente = Pago::query()->where('intento_pago_id', $intentoPago->id)->first()) !== null) {
            return $existente;
        }

        return DB::transaction(function () use ($cuenta, $metodo, $montoCentavos, $fecha, $claveIdempotencia, $usuario, $pedido, $cliente, $documento, $intentoPago, $referencia, $notas): Pago {
            if ($pedido !== null) {
                // Serializa con entregas y otros cobros del mismo pedido (orden de bloqueo: pedido → pagos → documentos).
                $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                $cliente ??= $pedido->cliente;
            }

            $documentos = $this->documentosPorCobrar($pedido, $documento);
            $categoria = $documentos->first()->categoria ?? CategoriaFinanciera::sistema('anticipos_clientes');

            $pago = $this->pagos->ejecutar(
                TipoPago::CobroCliente, DireccionPago::Entrada, $cuenta, $metodo, $montoCentavos, $fecha, $claveIdempotencia,
                $categoria, $usuario, $pedido, $cliente ?? ($documento?->contraparte instanceof Cliente ? $documento->contraparte : null),
                $intentoPago, $referencia, $notas, porAplicar: true,
            );

            if (! $pago->wasRecentlyCreated) {
                return $pago;
            }

            $restante = $montoCentavos;

            foreach ($documentos as $porCobrar) {
                if ($restante === 0) {
                    break;
                }

                $monto = min($restante, $porCobrar->saldo_centavos);
                $this->aplicar->ejecutar($pago, $porCobrar, $monto, $fecha, $usuario);
                $restante -= $monto;
            }

            if ($pedido !== null) {
                $this->eventos->ejecutar(
                    $pedido, 'cobro', 'Cobro '.$pago->folio.' por '.'$'.Importe::aPesos($montoCentavos).' ('.$metodo->etiqueta().')',
                    $usuario, datos: ['pago_id' => $pago->id, 'monto_centavos' => $montoCentavos],
                );
                $this->estadoPago->ejecutar($pedido, $usuario);
            }

            return $pago->refresh();
        });
    }

    /**
     * Documentos por cobrar positivos con saldo, bloqueados, en orden de antigüedad.
     *
     * @return Collection<int, DocumentoSaldo>
     */
    private function documentosPorCobrar(?Pedido $pedido, ?DocumentoSaldo $documento): Collection
    {
        $consulta = DocumentoSaldo::query()
            ->with('categoria')
            ->where('naturaleza', NaturalezaDocumento::PorCobrar)
            ->whereIn('estado', [EstadoDocumentoSaldo::Pendiente, EstadoDocumentoSaldo::Parcial])
            ->where('saldo_centavos', '>', 0)
            ->orderBy('fecha_documento')
            ->orderBy('id')
            ->lockForUpdate();

        if ($documento !== null) {
            return $consulta->whereKey($documento->id)->get();
        }

        if ($pedido === null) {
            return new Collection;
        }

        $ventas = Venta::query()->where('pedido_id', $pedido->id)->pluck('id');

        return $consulta->where('origen_type', (new Venta)->getMorphClass())->whereIn('origen_id', $ventas)->get();
    }
}
