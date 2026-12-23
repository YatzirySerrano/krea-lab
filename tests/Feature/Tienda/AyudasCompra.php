<?php

use App\Enums\PasarelaPago;
use App\Enums\TipoMetodoEnvio;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ConfiguracionPasarela;
use App\Models\CuentaFinanciera;
use App\Models\MetodoEnvio;
use App\Models\Producto;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;

/*
| Escenarios compartidos de las pruebas de compra en línea (carrito, checkout, pago, portal).
*/

if (! function_exists('almacenTienda')) {
    function almacenTienda(): Almacen
    {
        return Almacen::query()->where('es_predeterminado', true)->first()
            ?? Almacen::factory()->create(['es_predeterminado' => true]);
    }

    /**
     * Variante publicada con existencias en el almacén predeterminado.
     *
     * @param  array<string, mixed>  $variante
     * @param  array<string, mixed>  $producto
     */
    function varianteEnVenta(int $precioCentavos = 25000, ?string $existencias = '5', array $variante = [], array $producto = []): VarianteProducto
    {
        $modelo = Producto::factory()->publicado()->create($producto);
        $creada = VarianteProducto::factory()->conInventario()->create(['producto_id' => $modelo->id, 'precio_centavos' => $precioCentavos, ...$variante]);

        if ($existencias !== null) {
            app(ServicioInventario::class)->registrar($creada->articulo, almacenTienda(), TipoMovimientoInventario::InventarioInicial, $existencias, '10');
        }

        return $creada->load('producto');
    }

    /**
     * Pasarela lista para cobrar (simulador en pruebas) con todos los métodos y la cuenta que recibe.
     *
     * @param  array<string, mixed>  $cambios
     */
    function pasarelaLista(array $cambios = []): ConfiguracionPasarela
    {
        $configuracion = ConfiguracionPasarela::vigente();
        $configuracion->forceFill([
            'pasarela' => PasarelaPago::Openpay,
            'modo' => ConfiguracionPasarela::MODO_SANDBOX,
            'cuenta_financiera_id' => CuentaFinanciera::factory()->pasarela()->create()->id,
            'metodo_tarjeta' => true,
            'metodo_tienda' => true,
            'metodo_spei' => true,
            ...$cambios,
        ])->save();

        return $configuracion;
    }

    function recogerEnTienda(): MetodoEnvio
    {
        return MetodoEnvio::query()->forceCreate([
            'nombre' => 'Recoger en el taller',
            'clave' => 'recoger_'.fake()->unique()->numberBetween(1, 99999),
            'tipo' => TipoMetodoEnvio::RecogerEnTienda,
            'activo' => true,
            'orden' => 0,
        ]);
    }

    function comprador(): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('cliente');

        return $usuario;
    }
}
