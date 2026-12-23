<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\GestionarClientes;
use App\Actions\Comercial\GestionarPedidos;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoCarrito;
use App\Enums\EstadoEnvio;
use App\Models\Carrito;
use App\Models\Cliente;
use App\Models\ConfiguracionPasarela;
use App\Models\DireccionCliente;
use App\Models\Envio;
use App\Models\MetodoEnvio;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Tienda\CotizadorEnvios;
use App\Services\Tienda\DocumentosLegalesCompra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checkout: convierte el carrito en un pedido `tienda_en_linea` en borrador con las Actions comerciales existentes
 * (`GestionarPedidos::crear`, importes de `CalcularImportesPedido`), su envío y la reserva de existencias.
 *
 * Decisión: la compra requiere cuenta verificada (el carrito sí funciona como invitado y se fusiona al iniciar
 * sesión). Así el pedido, sus pagos y sus referencias se consultan en el portal autenticado, sin enlaces firmados.
 *
 * Todo ocurre en una transacción con el carrito bloqueado: un doble envío no crea dos pedidos. El pedido queda en
 * borrador hasta que la pasarela confirme el pago (entonces se confirma).
 *
 * Promociones: el carrito se recalcula con promociones y cupones bloqueados; el precio nunca viene del cliente. Un
 * cupón capturado que ya no aplica detiene el checkout (el cliente decide si continúa sin él). Los usos quedan
 * `reservado` en esta misma transacción (`PromocionesPedidoTienda::reservar`).
 *
 * @phpstan-type DatosCheckout array{telefono: string, metodo_envio_id: int, direccion_id?: int|null, direccion?: array<string, mixed>|null, guardar_direccion?: bool, notas?: string|null}
 */
class CrearPedidoTienda
{
    public function __construct(
        private readonly CalcularCarrito $calcular,
        private readonly GestionarPedidos $pedidos,
        private readonly GestionarClientes $clientes,
        private readonly ClienteDeUsuario $clienteDeUsuario,
        private readonly CotizadorEnvios $envios,
        private readonly ReservarExistenciasPedido $reservas,
        private readonly DocumentosLegalesCompra $legales,
        private readonly PromocionesPedidoTienda $promociones,
    ) {}

    /**
     * @param  DatosCheckout  $datos
     *
     * @throws ValidationException
     */
    public function ejecutar(Carrito $carrito, User $usuario, array $datos): Pedido
    {
        return DB::transaction(function () use ($carrito, $usuario, $datos): Pedido {
            $carrito = Carrito::query()->whereKey($carrito->id)->lockForUpdate()->firstOrFail();

            if ($carrito->estado !== EstadoCarrito::Activo || $carrito->usuario_id !== $usuario->id) {
                throw ValidationException::withMessages(['carrito' => 'Tu carrito ya se convirtió en un pedido o no está disponible.']);
            }

            // El cliente existe antes de evaluar promociones: los límites por cliente necesitan identificarlo.
            $cliente = $this->clienteDeUsuario->obtenerOCrear($usuario);
            $resumen = $this->calcular->ejecutar($carrito, bloquear: true);

            if (! $resumen['puedeComprar']) {
                throw ValidationException::withMessages(['carrito' => 'Revisa tu carrito: hay productos que ya no se pueden comprar.']);
            }

            if ($resumen['cupon'] !== null && ! $resumen['cupon']['aplicado']) {
                throw ValidationException::withMessages(['cupon' => "El cupón {$resumen['cupon']['codigo']} no se puede aplicar: ".($resumen['cupon']['mensaje'] ?? 'no está disponible.').' Quítalo de tu carrito para continuar.']);
            }
            $metodo = MetodoEnvio::query()->where('activo', true)->find($datos['metodo_envio_id']);

            if ($metodo === null) {
                throw ValidationException::withMessages(['metodo_envio_id' => 'El método de envío ya no está disponible.']);
            }

            $direccion = null;

            if ($metodo->tipo->requiereDireccion()) {
                $direccion = $this->direccion($cliente->id, $datos);
            }

            $opcion = $this->envios->opcion($metodo, $direccion?->codigo_postal, $resumen['totalCentavos'], $resumen['pesoGramos'], $resumen['pesoCompleto']);

            if ($opcion === null) {
                throw ValidationException::withMessages(['metodo_envio_id' => 'El método de envío no está disponible para esta dirección.']);
            }

            $lineas = $resumen['entradas'];

            if ($opcion['costoCentavos'] > 0) {
                $lineas[] = [
                    'concepto' => ConceptoLinea::Envio,
                    'descripcion' => "Envío: {$metodo->nombre}",
                    'cantidad' => '1',
                    'precio_lista_centavos' => $opcion['costoCentavos'],
                    'precio_incluye_impuestos' => true,
                    'impuesto' => $metodo->impuesto,
                ];
            }

            $pedido = $this->pedidos->crear($cliente, CanalPedido::TiendaEnLinea, $lineas, 0, $usuario, [
                'notas' => $datos['notas'] ?? null,
                'direccion' => $direccion,
            ], descuentosDePromocion: true);

            if ($resumen['resultadoPromociones'] !== null) {
                $this->promociones->reservar($pedido, $resumen['resultadoPromociones'], $cliente);
            }

            $pedido->forceFill([
                'contacto' => ['nombre' => $usuario->name, 'correo' => $usuario->email, 'telefono' => $datos['telefono']],
                'terminos_aceptados_en' => CarbonImmutable::now(),
                'huella_terminos' => $this->legales->huellaTerminos(),
            ])->save();

            Envio::query()->forceCreate([
                'pedido_id' => $pedido->id,
                'metodo_envio_id' => $metodo->id,
                'tipo' => $metodo->tipo,
                'nombre_metodo' => $metodo->nombre,
                'costo_centavos' => $opcion['costoCentavos'],
                'envio_gratis' => $opcion['gratis'],
                'dias_entrega_minimo' => $opcion['diasEntregaMinimo'],
                'dias_entrega_maximo' => $opcion['diasEntregaMaximo'],
                'estado' => EstadoEnvio::Pendiente,
            ]);

            $this->reservas->ejecutar($pedido, CarbonImmutable::now()->addMinutes(ConfiguracionPasarela::vigente()->minutosReserva()));

            $carrito->forceFill(['estado' => EstadoCarrito::Convertido, 'pedido_id' => $pedido->id, 'ultima_actividad_en' => CarbonImmutable::now()])->save();

            return $pedido;
        });
    }

    /**
     * Dirección guardada del propio cliente (nunca de otro) o una nueva, que se guarda si el cliente lo pide.
     *
     * @param  DatosCheckout  $datos
     *
     * @throws ValidationException
     */
    private function direccion(int $clienteId, array $datos): DireccionCliente
    {
        if (! empty($datos['direccion_id'])) {
            $direccion = DireccionCliente::query()->where('cliente_id', $clienteId)->find($datos['direccion_id']);

            if ($direccion === null) {
                throw ValidationException::withMessages(['direccion_id' => 'Elige una de tus direcciones guardadas.']);
            }

            return $direccion;
        }

        if (empty($datos['direccion'])) {
            throw ValidationException::withMessages(['direccion' => 'Indica la dirección de entrega.']);
        }

        $campos = array_intersect_key($datos['direccion'], array_flip(['etiqueta', 'destinatario', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'municipio', 'estado', 'codigo_postal', 'referencias']));

        if (! empty($datos['guardar_direccion'])) {
            $cliente = Cliente::query()->findOrFail($clienteId);

            return $this->clientes->guardarDireccion($cliente, [...$campos, 'pais' => 'MX', 'es_predeterminada' => ! $cliente->direcciones()->exists()]);
        }

        return new DireccionCliente([...$campos, 'pais' => 'MX']);
    }
}
