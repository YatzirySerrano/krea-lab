<?php

namespace Tests\Feature\Finanzas;

use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Actions\Produccion\GestionarVersionesReceta;
use App\Enums\CanalPedido;
use App\Enums\DireccionPago;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoPago;
use App\Enums\EstadoProducto;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoPago;
use App\Enums\TipoComponenteReceta;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoPago;
use App\Enums\TipoProducto;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\TransferenciaInterna;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\Venta;
use App\Models\VersionReceta;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Datos comunes de FINANCIAL_SCENARIOS §2 y utilidades para medir deltas de indicadores e invariantes globales.
 *
 * El inventario inicial se registra en 2025 (fuera del rango medido) para que la identidad de flujo G4 se evalúe
 * solo sobre los hechos del escenario. Los escenarios ocurren el 2026-12-15 14:00 hora de Ciudad de México.
 */
final class MundoFinanciero
{
    public const string AHORA = '2026-12-15 20:00:00';

    public const array INDICADORES = ['VN', 'Cob', 'Fop', 'Finv', 'Ffin', 'CxC', 'Ant', 'CxP', 'Pres', 'UB', 'GO', 'Inv', 'RF'];

    public User $usuario;

    public CuentaFinanciera $caja;

    public CuentaFinanciera $banco;

    public CuentaFinanciera $openpay;

    public Impuesto $iva;

    public Almacen $almacen;

    public VarianteProducto $variante;

    public Cliente $cliente;

    /** Filamento con existencia previa de 2 000 g a CPP 40 (E12). */
    public Material $filamento;

    /** Lámina de acrílico con 1 pieza a CPP 12000 (E21-A). */
    public Material $acrilico;

    /** P: fabricado sobre pedido a 116000; receta con material 32000 + empaque 8000 = 40000 por pieza (E05, E07-B). */
    public VarianteProducto $fabricadoP;

    /** Q: fabricado a 11600; 120 g de filamento (CPP 35) con 5 % de merma + un empaque de 800 por pieza (E20–E22). */
    public VarianteProducto $fabricadoQ;

    /** @var array<string, mixed> */
    public array $memoria = [];

    public static function crear(): self
    {
        $mundo = new self;
        $mundo->viajar('2025-06-01 18:00:00');

        $mundo->usuario = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
        $mundo->caja = CuentaFinanciera::factory()->caja()->create(['nombre' => 'CAJA']);
        $mundo->banco = CuentaFinanciera::factory()->banco()->create(['nombre' => 'BANCO']);
        $mundo->openpay = CuentaFinanciera::factory()->pasarela()->create(['nombre' => 'OPENPAY']);
        $mundo->iva = Impuesto::factory()->create(['tasa' => '0.160000']);
        $mundo->almacen = Almacen::factory()->create(['es_predeterminado' => true]);
        $producto = Producto::factory()->create([
            'nombre' => 'Lámpara grabada',
            'estado' => EstadoProducto::Publicado,
            'impuesto_id' => $mundo->iva->id,
            'precio_incluye_impuestos' => true,
        ]);
        $mundo->variante = VarianteProducto::factory()->conInventario()->create(['producto_id' => $producto->id, 'precio_centavos' => 116000]);
        $mundo->cliente = Cliente::factory()->create();

        $inventario = app(ServicioInventario::class);
        $inventario->registrar($mundo->variante->articulo, $mundo->almacen, TipoMovimientoInventario::InventarioInicial, '10', '40000');
        $mundo->filamento = Material::factory()->create();
        $inventario->registrar($mundo->filamento->articulo, $mundo->almacen, TipoMovimientoInventario::InventarioInicial, '2000', '40');
        $mundo->acrilico = Material::factory()->create();
        $inventario->registrar($mundo->acrilico->articulo, $mundo->almacen, TipoMovimientoInventario::InventarioInicial, '1', '12000');
        $mundo->fabricadoP = $mundo->fabricado('Placa personalizada', 116000, [[TipoComponenteReceta::Material, '1', '0', '32000', '5'], [TipoComponenteReceta::Empaque, '1', '0', '8000', '5']]);
        $mundo->fabricadoQ = $mundo->fabricado('Figura impresa', 11600, [[TipoComponenteReceta::Material, '120', '5', '35', '5000'], [TipoComponenteReceta::Empaque, '1', '0', '800', '100']]);

        $mundo->viajar(self::AHORA);

        return $mundo;
    }

    /**
     * Producto fabricado sobre pedido con receta activa (sin operaciones) y existencias de sus componentes.
     *
     * @param  list<array{TipoComponenteReceta, string, string, string, string}>  $componentes  tipo, cantidad por pieza, % de merma, CPP, existencia
     */
    private function fabricado(string $nombre, int $precio, array $componentes): VarianteProducto
    {
        $producto = Producto::factory()->create([
            'nombre' => $nombre,
            'tipo' => TipoProducto::BajoPedido,
            'estado' => EstadoProducto::Publicado,
            'impuesto_id' => $this->iva->id,
            'precio_incluye_impuestos' => true,
        ]);
        $variante = VarianteProducto::factory()->conInventario()->create(['producto_id' => $producto->id, 'precio_centavos' => $precio]);
        $unidad = UnidadMedida::query()->firstOrCreate(['clave' => 'pza'], ['nombre' => 'Pieza', 'magnitud' => 'unidad', 'factor_base' => '1']);
        $receta = Receta::query()->create(['producto_id' => $producto->id, 'nombre' => $nombre]);
        $version = VersionReceta::query()->create(['receta_id' => $receta->id, 'numero' => 1]);

        foreach ($componentes as [$tipo, $cantidad, $merma, $costo, $existencia]) {
            $articulo = Material::factory()->create()->articulo()->firstOrFail();
            $articulo->forceFill(['unidad_medida_id' => $unidad->id])->save();
            app(ServicioInventario::class)->registrar($articulo, $this->almacen, TipoMovimientoInventario::InventarioInicial, $existencia, $costo);
            $version->componentes()->create(['tipo' => $tipo, 'articulo_inventario_id' => $articulo->id, 'cantidad' => $cantidad, 'unidad_medida_id' => $unidad->id, 'merma_porcentaje' => $merma]);
        }

        app(GestionarVersionesReceta::class)->activar($version, $this->usuario);

        return $variante;
    }

    public function viajar(string $instanteUtc): void
    {
        Carbon::setTestNow(CarbonImmutable::parse($instanteUtc, 'UTC'));
    }

    public function rango(): RangoComercial
    {
        return RangoComercial::dias('2026-01-01', '2027-12-31');
    }

    /**
     * @return array<string, int>
     */
    public function indicadores(): array
    {
        $servicio = app(IndicadoresFinancieros::class);
        $rango = $this->rango();
        $flujo = $servicio->flujoEfectivo($rango);

        return [
            'VN' => $servicio->ventasNetas($rango),
            'Cob' => $servicio->cobros($rango),
            'Fop' => $flujo['operacion'],
            'Finv' => $flujo['inversion'],
            'Ffin' => $flujo['financiamiento'],
            'CxC' => $servicio->cuentasPorCobrar(),
            'Ant' => $servicio->anticipos(),
            'CxP' => $servicio->cuentasPorPagar(),
            'Pres' => $servicio->prestamos(),
            'UB' => $servicio->utilidadBruta($rango),
            'GO' => $servicio->gastosOperativos($rango),
            'Inv' => $servicio->inventario(),
            'RF' => $servicio->resultadoFinanciero($rango),
        ];
    }

    /**
     * Deltas distintos de cero respecto de una medición previa.
     *
     * @param  array<string, int>  $antes
     * @return array<string, int>
     */
    public function delta(array $antes): array
    {
        $despues = $this->indicadores();
        $delta = [];

        foreach (self::INDICADORES as $clave) {
            if ($despues[$clave] !== $antes[$clave]) {
                $delta[$clave] = $despues[$clave] - $antes[$clave];
            }
        }

        return $delta;
    }

    /**
     * Ejecuta un paso y verifica que los indicadores cambien exactamente lo esperado (tabla del escenario).
     *
     * @param  array<string, int>  $esperado  Solo deltas distintos de cero.
     */
    public function paso(array $esperado, Closure $accion): mixed
    {
        $antes = $this->indicadores();
        $resultado = $accion();

        $ordenado = [];

        foreach (self::INDICADORES as $clave) {
            if (isset($esperado[$clave])) {
                $ordenado[$clave] = $esperado[$clave];
            }
        }

        expect($this->delta($antes))->toBe($ordenado);

        return $resultado;
    }

    public function pedido(string $cantidad = '1'): Pedido
    {
        $pedidos = app(GestionarPedidos::class);
        $pedido = $pedidos->crear($this->cliente, CanalPedido::TiendaEnLinea, [['variante' => $this->variante, 'cantidad' => $cantidad]], 0, $this->usuario);

        return $pedidos->confirmar($pedido, $this->usuario);
    }

    public function cobrar(Pedido $pedido, int $monto, CuentaFinanciera $cuenta, MetodoPago $metodo, string $clave): Pago
    {
        return app(RegistrarCobroCliente::class)->ejecutar($cuenta, $metodo, $monto, CarbonImmutable::now(), $clave, $this->usuario, $pedido);
    }

    public function entregar(Pedido $pedido, string $clave = 'total', ?CarbonImmutable $vencimiento = null): Venta
    {
        return app(EntregarPedido::class)->ejecutar($pedido, $this->usuario, $clave, fechaVencimiento: $vencimiento);
    }

    public function documentoDe(Venta $venta): DocumentoSaldo
    {
        return DocumentoSaldo::query()->where('origen_type', 'venta')->where('origen_id', $venta->id)->sole();
    }

    /**
     * Invariantes globales G2, G3, G4 y consistencia de saldos (FINANCIAL_SCENARIOS §3).
     */
    public function verificarInvariantes(): void
    {
        $servicio = app(IndicadoresFinancieros::class);

        foreach (Pago::query()->get() as $pago) {
            expect(MovimientoFinanciero::query()->where('origen_type', 'pago')->where('origen_id', $pago->id)->count())->toBe(1, "G2: el pago {$pago->folio} debe tener un movimiento");

            $aplicado = (int) $pago->aplicaciones()->where('estado', EstadoAplicacion::Activa)->sum('monto_centavos');
            expect($aplicado)->toBeLessThanOrEqual($pago->monto_centavos);

            if ($pago->tipo === TipoPago::CobroCliente && $pago->direccion === DireccionPago::Entrada && $pago->estado === EstadoPago::Registrado) {
                $reembolsado = (int) $pago->reembolsos()->whereNull('nota_credito_id')->where('estado', EstadoReembolso::Procesado)->sum('monto_centavos');
                expect($pago->saldo_no_aplicado_centavos)->toBe($pago->monto_centavos - $aplicado - $reembolsado, "G3: saldo no aplicado de {$pago->folio}");
            }
        }

        foreach (TransferenciaInterna::query()->get() as $transferencia) {
            expect($transferencia->movimientos()->count())->toBe(2, 'G2: una transferencia, dos movimientos');
        }

        foreach (DocumentoSaldo::query()->whereNull('revierte_a_id')->whereNull('cancelado_en')->get() as $documento) {
            $aplicado = (int) $documento->aplicaciones()->where('estado', EstadoAplicacion::Activa)->sum('monto_centavos');
            $signo = $documento->total_centavos < 0 ? -1 : 1;

            expect($aplicado)->toBeLessThanOrEqual(abs($documento->total_centavos))
                ->and($documento->saldo_centavos)->toBe($documento->total_centavos - $signo * $aplicado, "G3: saldo del documento {$documento->folio}");
        }

        foreach ([$this->caja, $this->banco, $this->openpay] as $cuenta) {
            $movimientos = MovimientoFinanciero::query()->where('cuenta_financiera_id', $cuenta->id)->get();
            $esperado = $cuenta->saldo_inicial_centavos
                + (int) $movimientos->where('tipo.value', 'entrada')->sum('monto_centavos')
                - (int) $movimientos->where('tipo.value', 'salida')->sum('monto_centavos');

            expect($servicio->saldoCuenta($cuenta))->toBe($esperado, "G3: saldo de {$cuenta->nombre}");
        }

        expect($servicio->flujoOperacionConciliado($this->rango()))->toBe($servicio->flujoEfectivo($this->rango())['operacion'], 'G4: identidad de flujo de operación');
    }
}
