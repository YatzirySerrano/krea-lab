<?php

namespace App\Actions\Comercial;

use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Enums\CanalPedido;
use App\Enums\MetodoPago;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Venta de contado de mostrador con entrega inmediata (E01), contrato para el futuro punto de venta. En una sola
 * transacción: venta → documento por cobrar → pago → aplicación (+ salida de inventario). Ingreso una vez,
 * entrada de efectivo una vez, CxC 0. Si algo falla no queda ninguna fila (G7).
 *
 * Idempotente por `claveIdempotencia` (la del ticket del POS): reintentar devuelve la misma venta.
 *
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 */
class RegistrarVentaContado
{
    public function __construct(
        private readonly CalcularImportesPedido $calcular,
        private readonly ReconocerVenta $reconocer,
        private readonly RegistrarCobroCliente $cobros,
    ) {}

    /**
     * @param  list<LineaEntrada>  $lineas
     *
     * @throws ValidationException
     */
    public function ejecutar(
        array $lineas,
        CuentaFinanciera $cuenta,
        MetodoPago $metodo,
        User $usuario,
        string $claveIdempotencia,
        ?Cliente $cliente = null,
        int $descuentoGlobalCentavos = 0,
        ?Almacen $almacen = null,
        ?CarbonInterface $fecha = null,
        ?string $referencia = null,
        CanalPedido $canal = CanalPedido::PuntoVenta,
    ): Venta {
        $clave = "contado:{$claveIdempotencia}";

        if (($existente = Venta::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        $importes = $this->calcular->ejecutar($lineas, $descuentoGlobalCentavos);
        $conDescuento = $descuentoGlobalCentavos > 0 || array_sum(array_column($importes['lineas'], 'descuento_linea_centavos')) > 0;

        if ($conDescuento && ! $usuario->can('comercial.pedidos.autorizar_descuentos')) {
            throw ValidationException::withMessages(['descuento_global' => 'No tienes autorización para otorgar descuentos.']);
        }

        return DB::transaction(function () use ($importes, $cuenta, $metodo, $usuario, $clave, $cliente, $almacen, $fecha, $referencia, $canal): Venta {
            $fecha ??= CarbonImmutable::now();
            $venta = $this->reconocer->ejecutar(
                array_map(fn (array $linea): array => [...$linea, 'linea_pedido_id' => null], $importes['lineas']),
                $canal, $fecha, $clave, $usuario, cliente: $cliente, almacen: $almacen,
            );

            /** @var DocumentoSaldo $documento */
            $documento = DocumentoSaldo::query()->where('origen_type', $venta->getMorphClass())->where('origen_id', $venta->id)->firstOrFail();

            if ($venta->total_centavos > 0) {
                $this->cobros->ejecutar(
                    $cuenta, $metodo, $venta->total_centavos, $fecha, "{$clave}:cobro", $usuario,
                    cliente: $cliente, documento: $documento, referencia: $referencia ?? $venta->folio,
                );
            }

            return $venta;
        });
    }
}
