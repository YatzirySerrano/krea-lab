<?php

namespace App\Actions\Comercial;

use App\Actions\Finanzas\AplicarPago;
use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Actions\Finanzas\CrearDocumentoSaldo;
use App\Actions\Posventa\GestionarGarantias;
use App\Enums\CanalPedido;
use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoPago;
use App\Models\Almacen;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\ComponentePaquete;
use App\Models\DocumentoSaldo;
use App\Models\LineaVenta;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\Venta;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reconocimiento del ingreso (FINANCIAL_RULES §3): crea la venta con lo entregado, su documento por cobrar, la
 * salida de inventario `salida_venta` de cada línea con control de inventario (costo de ventas, idempotente por
 * `venta:{id}:linea:{linea_id}`; los paquetes descargan sus componentes) y aplica los anticipos del pedido en orden de `fecha_pago`. Todo en una
 * transacción. Idempotente por `clave_idempotencia` de la venta: reintentar devuelve la venta existente.
 *
 * Uso interno de `EntregarPedido`, `RegistrarVentaContado` y del cargo por cancelación.
 *
 * @phpstan-type LineaReconocida array{linea_pedido_id: int|null, variante_producto_id: int|null, concepto: \App\Enums\ConceptoLinea, descripcion: string, sku: string|null, cantidad: string, precio_unitario_centavos: int, impuesto_id: int|null, tasa_impuesto: string, importe_bruto_centavos: int, descuento_centavos: int, subtotal_centavos: int, impuesto_centavos: int, total_centavos: int, costo_unitario_estimado_centavos: int|null}
 */
class ReconocerVenta
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly CrearDocumentoSaldo $documentos,
        private readonly AplicarPago $aplicar,
        private readonly ServicioInventario $inventario,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
        private readonly GestionarGarantias $garantias,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $lineas  Líneas con las claves de `LineaReconocida` (se ignoran las demás).
     *
     * @throws ValidationException
     */
    public function ejecutar(
        array $lineas,
        CanalPedido $canal,
        CarbonInterface $fecha,
        string $claveIdempotencia,
        User $usuario,
        ?Pedido $pedido = null,
        ?Cliente $cliente = null,
        ?Almacen $almacen = null,
        ?CarbonInterface $fechaVencimiento = null,
    ): Venta {
        if (($existente = Venta::query()->where('clave_idempotencia', $claveIdempotencia)->first()) !== null) {
            return $existente;
        }

        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'No hay nada que reconocer.']);
        }

        return DB::transaction(function () use ($lineas, $canal, $fecha, $claveIdempotencia, $usuario, $pedido, $cliente, $almacen, $fechaVencimiento): Venta {
            $periodo = $this->periodos->ejecutar($fecha);
            $columnas = ['importe_bruto_centavos', 'descuento_centavos', 'subtotal_centavos', 'impuesto_centavos', 'total_centavos'];
            $totales = [];

            foreach ($columnas as $columna) {
                $totales[$columna] = array_sum(array_map(fn (array $linea): int => (int) $linea[$columna], $lineas));
            }

            $venta = Venta::query()->forceCreate([
                'folio' => $this->folios->siguiente('venta'),
                'pedido_id' => $pedido?->id,
                'cliente_id' => $cliente->id ?? $pedido?->cliente_id,
                'canal' => $canal,
                ...$totales,
                'reconocida_en' => $fecha,
                'periodo_financiero_id' => $periodo->id,
                'clave_idempotencia' => $claveIdempotencia,
                'creado_por' => $usuario->id,
            ]);

            foreach ($lineas as $linea) {
                $lineaVenta = LineaVenta::query()->forceCreate([
                    'venta_id' => $venta->id,
                    ...array_intersect_key($linea, array_flip([
                        'linea_pedido_id', 'variante_producto_id', 'concepto', 'descripcion', 'sku', 'cantidad',
                        'precio_unitario_centavos', 'impuesto_id', 'tasa_impuesto', 'importe_bruto_centavos',
                        'descuento_centavos', 'subtotal_centavos', 'impuesto_centavos', 'total_centavos',
                        'costo_unitario_estimado_centavos',
                    ])),
                ]);

                $this->descargarInventario($venta, $lineaVenta, $almacen, $usuario);
            }

            $documento = $this->documentos->ejecutar(
                NaturalezaDocumento::PorCobrar, CategoriaFinanciera::sistema('ventas_productos'),
                "Venta {$venta->folio}", $fecha, $venta->subtotal_centavos, $venta->impuesto_centavos,
                origen: $venta, contraparte: $venta->cliente_id !== null ? Cliente::query()->find($venta->cliente_id) : null,
                fechaVencimiento: $fechaVencimiento, usuario: $usuario,
            );

            if ($pedido !== null) {
                $this->aplicarAnticipos($pedido, $documento, $fecha, $usuario);
            }

            $this->auditoria->registrar(
                accion: 'reconocer_venta',
                modulo: 'comercial',
                entidad: $venta,
                valoresNuevos: ['folio' => $venta->folio, 'pedido_id' => $pedido?->id, ...$totales],
                descripcion: "Venta {$venta->folio} reconocida",
                usuario: $usuario,
            );

            // La vigencia de la garantía corre desde la venta, con la política vigente en ese momento.
            $this->garantias->asegurarDeVenta($venta);

            return $venta;
        });
    }

    /**
     * Salida `salida_venta` de la línea. Un paquete no tiene existencias propias: descarga cada componente con
     * inventario (cantidad × unidades por paquete, clave `venta:{id}:linea:{linea}:componente:{componente}`), de modo
     * que el costo de ventas de la línea es la suma de sus componentes y se consumen las reservas del pedido por
     * componente (las reservó `DisponibilidadCompra::requerimientos`).
     */
    private function descargarInventario(Venta $venta, LineaVenta $linea, ?Almacen $almacen, User $usuario): void
    {
        if ($linea->variante_producto_id === null) {
            return;
        }

        $variante = VarianteProducto::query()->withTrashed()->with(['articulo', 'producto' => fn ($q) => $q->withTrashed()])->find($linea->variante_producto_id);

        if ($variante === null) {
            return;
        }

        $salidas = [];

        if ($variante->producto->tipo->esPaquete()) {
            $componentes = ComponentePaquete::query()
                ->where('producto_id', $variante->producto_id)
                ->with(['variante' => fn ($q) => $q->withTrashed()->with('articulo')])
                ->orderBy('orden')
                ->orderBy('id')
                ->get();

            foreach ($componentes as $componente) {
                if ($componente->variante?->articulo !== null) {
                    $salidas[] = [
                        $componente->variante->articulo,
                        Decimal::multiplicar(Decimal::normalizar($linea->cantidad), Decimal::normalizar($componente->cantidad), Decimal::ESCALA_CANTIDAD),
                        "venta:{$venta->id}:linea:{$linea->id}:componente:{$componente->id}",
                    ];
                }
            }
        } elseif ($variante->articulo !== null) {
            $salidas[] = [$variante->articulo, $linea->cantidad, "venta:{$venta->id}:linea:{$linea->id}"];
        }

        if ($salidas === []) {
            return;
        }

        $almacen ??= Almacen::query()->where('activo', true)->where('es_predeterminado', true)->first();

        if ($almacen === null) {
            throw ValidationException::withMessages(['almacen_id' => 'No hay un almacén predeterminado activo para descargar el inventario de la venta.']);
        }

        $pedido = $venta->pedido_id !== null ? Pedido::query()->find($venta->pedido_id) : null;

        foreach ($salidas as [$articulo, $cantidad, $clave]) {
            // Reparte entre ubicaciones y lotes; solo toma lo no reservado, salvo las reservas del propio pedido.
            $this->inventario->registrarSalidaRepartida(
                $articulo, $almacen, TipoMovimientoInventario::SalidaVenta, $cantidad, $clave,
                origen: $venta,
                motivo: "Venta {$venta->folio}",
                usuario: $usuario,
                consumeReservasDe: $pedido,
            );
        }
    }

    /**
     * Aplica los anticipos del pedido al documento recién creado en orden de `fecha_pago` (§4).
     */
    private function aplicarAnticipos(Pedido $pedido, DocumentoSaldo $documento, CarbonInterface $fecha, User $usuario): void
    {
        $anticipos = Pago::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo', TipoPago::CobroCliente)
            ->where('direccion', DireccionPago::Entrada)
            ->where('estado', EstadoPago::Registrado)
            ->where('saldo_no_aplicado_centavos', '>', 0)
            ->orderBy('fecha_pago')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $pendiente = $documento->saldo_centavos;

        foreach ($anticipos as $anticipo) {
            if ($pendiente <= 0) {
                break;
            }

            $monto = min($pendiente, $anticipo->saldo_no_aplicado_centavos);
            $this->aplicar->ejecutar($anticipo, $documento, $monto, $fecha, $usuario);
            $pendiente -= $monto;
        }
    }
}
