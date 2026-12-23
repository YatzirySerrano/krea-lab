<?php

namespace App\Actions\Comercial;

use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Actions\Finanzas\CrearDocumentoSaldo;
use App\Enums\MotivoNotaCredito;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoMovimientoInventario;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\LineaNotaCredito;
use App\Models\LineaVenta;
use App\Models\MovimientoInventario;
use App\Models\NotaCredito;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Venta;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nota de crédito interna (no fiscal) sobre una venta reconocida (FINANCIAL_RULES §5.2). Reduce ventas netas en su
 * fecha sin editar la venta y genera un documento por cobrar **negativo**. En devoluciones con mercancía de líneas
 * con inventario registra la entrada `devolucion_cliente` en el almacén de la salida original y, si no es
 * revendible, una `merma` inmediata (gasto del periodo).
 *
 * Líneas: `cantidad` devuelta (devolución: importes proporcionales, la última devolución toma el remanente) o
 * `total_centavos` con impuesto (bonificación: base = round(total / (1 + tasa))). Σ notas de una línea ≤ su total.
 * Idempotente por `claveIdempotencia`.
 *
 * @phpstan-type LineaNota array{linea_venta_id: int, cantidad?: string|null, total_centavos?: int|null, revendible?: bool}
 */
class CrearNotaCredito
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly CrearDocumentoSaldo $documentos,
        private readonly ServicioInventario $inventario,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
        private readonly RegistrarEventoPedido $eventos,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
    ) {}

    /**
     * @param  list<LineaNota>  $lineas
     *
     * @throws ValidationException
     */
    public function ejecutar(
        Venta $venta,
        MotivoNotaCredito $motivo,
        array $lineas,
        User $usuario,
        string $claveIdempotencia,
        ?string $descripcion = null,
        ?CarbonInterface $fecha = null,
    ): NotaCredito {
        $clave = "venta:{$venta->id}:nota:{$claveIdempotencia}";

        if (($existente = NotaCredito::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Indica al menos una línea.']);
        }

        return DB::transaction(function () use ($venta, $motivo, $lineas, $usuario, $clave, $descripcion, $fecha): NotaCredito {
            $fecha ??= CarbonImmutable::now();
            $periodo = $this->periodos->ejecutar($fecha);

            /** @var Venta $venta */
            $venta = Venta::query()->whereKey($venta->id)->lockForUpdate()->firstOrFail();
            $calculadas = [];

            foreach ($lineas as $indice => $entrada) {
                /** @var LineaVenta|null $lineaVenta */
                $lineaVenta = $venta->lineas()->whereKey($entrada['linea_venta_id'])->first();

                if ($lineaVenta === null) {
                    throw ValidationException::withMessages(["lineas.{$indice}.linea_venta_id" => 'La línea no pertenece a la venta.']);
                }

                $calculadas[] = [$lineaVenta, $this->importes($lineaVenta, $entrada, $motivo, $indice), $entrada['revendible'] ?? true];
            }

            $totales = ['subtotal_centavos' => 0, 'impuesto_centavos' => 0, 'total_centavos' => 0];

            foreach ($calculadas as [, $importes]) {
                foreach ($totales as $columna => $valor) {
                    $totales[$columna] = $valor + $importes[$columna];
                }
            }

            if ($totales['total_centavos'] <= 0) {
                throw ValidationException::withMessages(['lineas' => 'La nota de crédito debe tener importe.']);
            }

            $nota = NotaCredito::query()->forceCreate([
                'folio' => $this->folios->siguiente('nota_credito'),
                'venta_id' => $venta->id,
                'cliente_id' => $venta->cliente_id,
                'motivo' => $motivo,
                'descripcion' => $descripcion,
                'fecha' => $fecha,
                ...$totales,
                'periodo_financiero_id' => $periodo->id,
                'clave_idempotencia' => $clave,
                'creado_por' => $usuario->id,
            ]);

            foreach ($calculadas as [$lineaVenta, $importes, $revendible]) {
                $reingresa = $motivo === MotivoNotaCredito::Devolucion && Decimal::esPositivo($importes['cantidad']);
                $lineaNota = LineaNotaCredito::query()->forceCreate([
                    'nota_credito_id' => $nota->id,
                    'linea_venta_id' => $lineaVenta->id,
                    ...$importes,
                    'reingresa_inventario' => $reingresa,
                    'revendible' => $revendible,
                ]);

                if ($reingresa) {
                    $this->reingresar($venta, $nota, $lineaVenta, $lineaNota, $revendible, $usuario);
                }
            }

            $this->documentos->ejecutar(
                NaturalezaDocumento::PorCobrar, CategoriaFinanciera::sistema('ventas_productos'),
                "Nota de crédito {$nota->folio} de la venta {$venta->folio}", $fecha,
                -$totales['subtotal_centavos'], -$totales['impuesto_centavos'],
                origen: $nota, contraparte: $venta->cliente_id !== null ? Cliente::query()->find($venta->cliente_id) : null,
                usuario: $usuario,
            );

            $this->auditoria->registrar(
                accion: 'crear_nota_credito',
                modulo: 'comercial',
                entidad: $nota,
                valoresNuevos: ['folio' => $nota->folio, 'venta' => $venta->folio, 'motivo' => $motivo->value, ...$totales],
                descripcion: "Nota de crédito {$nota->folio}",
                motivo: $descripcion,
                usuario: $usuario,
            );

            if ($venta->pedido_id !== null && ($pedido = Pedido::query()->find($venta->pedido_id)) !== null) {
                $this->eventos->ejecutar($pedido, 'nota_credito', "Nota de crédito {$nota->folio} ({$motivo->etiqueta()})", $usuario, datos: ['nota_credito_id' => $nota->id]);
                $this->estadoPago->ejecutar($pedido, $usuario);
            }

            return $nota;
        });
    }

    /**
     * @param  LineaNota  $entrada
     * @return array{cantidad: string, subtotal_centavos: int, impuesto_centavos: int, total_centavos: int}
     */
    private function importes(LineaVenta $linea, array $entrada, MotivoNotaCredito $motivo, int $indice): array
    {
        $previas = LineaNotaCredito::query()->where('linea_venta_id', $linea->id)->get();
        $acreditado = (int) $previas->sum('total_centavos');
        $cantidadDevuelta = $previas->reduce(fn (string $suma, LineaNotaCredito $l): string => Decimal::sumar($suma, Decimal::normalizar($l->cantidad)), '0');
        $campo = "lineas.{$indice}";

        if ($motivo === MotivoNotaCredito::Devolucion) {
            $cantidad = Decimal::normalizar((string) ($entrada['cantidad'] ?? '0'));
            $disponible = Decimal::restar(Decimal::normalizar($linea->cantidad), $cantidadDevuelta);

            if (! Decimal::esPositivo($cantidad) || Decimal::comparar($cantidad, $disponible) > 0) {
                throw ValidationException::withMessages(["{$campo}.cantidad" => "La cantidad devuelta debe ser mayor que cero y no exceder {$disponible}."]);
            }

            if (Decimal::comparar($cantidad, $disponible) === 0 && $previas->isEmpty()) {
                $subtotal = $linea->subtotal_centavos;
                $total = $linea->total_centavos;
            } elseif (Decimal::comparar($cantidad, $disponible) === 0) {
                $subtotal = $linea->subtotal_centavos - (int) $previas->sum('subtotal_centavos');
                $total = $linea->total_centavos - $acreditado;
            } else {
                $factor = Decimal::dividir($cantidad, Decimal::normalizar($linea->cantidad), 10);
                $subtotal = Decimal::redondearEntero(Decimal::multiplicar((string) $linea->subtotal_centavos, $factor, 10));
                $total = Decimal::redondearEntero(Decimal::multiplicar((string) $linea->total_centavos, $factor, 10));
            }
        } else {
            $cantidad = '0.0000';
            $total = (int) ($entrada['total_centavos'] ?? 0);

            if ($total <= 0) {
                throw ValidationException::withMessages(["{$campo}.total_centavos" => 'El importe de la bonificación debe ser mayor que cero.']);
            }

            $subtotal = CalcularImportesPedido::baseDesdeTotal($total, Decimal::normalizar($linea->tasa_impuesto, Decimal::ESCALA_COSTO));
        }

        if ($acreditado + $total > $linea->total_centavos) {
            throw ValidationException::withMessages(["{$campo}.total_centavos" => 'La suma de notas de crédito excede el total de la línea.']);
        }

        return ['cantidad' => $cantidad, 'subtotal_centavos' => $subtotal, 'impuesto_centavos' => $total - $subtotal, 'total_centavos' => $total];
    }

    /**
     * Reingresa lo devuelto al almacén, la ubicación y el lote de la salida original. Un paquete reingresa sus
     * componentes en la proporción en que salieron (`venta:{id}:linea:{linea}:componente:{componente}`). Si la salida se
     * repartió en piezas (`…:p{n}`, varias ubicaciones o lotes), la devolución vuelve a esas filas
     * (`ServicioInventario::reintegrarEnOrigen`) y la merma de lo no revendible sale de las mismas.
     */
    private function reingresar(Venta $venta, NotaCredito $nota, LineaVenta $lineaVenta, LineaNotaCredito $lineaNota, bool $revendible, User $usuario): void
    {
        $prefijo = "venta:{$venta->id}:linea:{$lineaVenta->id}";
        $salidas = MovimientoInventario::query()
            ->where(fn ($consulta) => $consulta->where('clave_idempotencia', $prefijo)
                ->orWhere('clave_idempotencia', 'like', "{$prefijo}:p%")
                ->orWhere('clave_idempotencia', 'like', "{$prefijo}:componente:%"))
            ->orderBy('id')
            ->get();
        $vendida = Decimal::normalizar($lineaVenta->cantidad);
        $devuelta = Decimal::normalizar($lineaNota->cantidad);
        $grupos = $salidas->groupBy(fn (MovimientoInventario $salida): string => (string) preg_replace('/:p\d+$/', '', (string) $salida->clave_idempotencia));

        foreach ($grupos as $claveSalida => $piezas) {
            $sufijo = $claveSalida === $prefijo ? '' : ':'.substr((string) $claveSalida, strlen($prefijo) + 1);
            $salido = '0';

            foreach ($piezas as $pieza) {
                $salido = Decimal::sumar($salido, ltrim(Decimal::normalizar($pieza->cantidad), '-'));
            }

            $cantidad = Decimal::normalizar(Decimal::multiplicar($devuelta, Decimal::dividir($salido, $vendida)), Decimal::ESCALA_CANTIDAD);

            if (! Decimal::esPositivo($cantidad)) {
                continue;
            }

            $entradas = $this->inventario->reintegrarEnOrigen(
                $piezas, TipoMovimientoInventario::DevolucionCliente, $cantidad, "nota_credito:{$nota->id}:linea:{$lineaNota->id}{$sufijo}",
                origen: $nota, motivo: "Devolución {$nota->folio}", usuario: $usuario,
            );

            if (! $revendible) {
                foreach ($entradas as $entrada) {
                    $this->inventario->registrar(
                        $entrada->articulo, $entrada->almacen, TipoMovimientoInventario::Merma, Decimal::normalizar($entrada->cantidad),
                        origen: $nota, motivo: "Devolución no revendible {$nota->folio}", claveIdempotencia: "{$entrada->clave_idempotencia}:merma", usuario: $usuario,
                        ubicacion: $entrada->ubicacion, lote: $entrada->lote,
                    );
                }
            }
        }
    }
}
