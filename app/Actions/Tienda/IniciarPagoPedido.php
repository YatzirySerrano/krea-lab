<?php

namespace App\Actions\Tienda;

use App\Enums\CanalPedido;
use App\Enums\EstadoCargoPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Enums\MetodoIntentoPago;
use App\Enums\PasarelaPago;
use App\Models\ConfiguracionPasarela;
use App\Models\IntentoPago;
use App\Models\Pedido;
use App\Services\Pagos\DatosClientePasarela;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\ResultadoCargo;
use App\Services\Pagos\SolicitudCargoReferencia;
use App\Services\Pagos\SolicitudCargoTarjeta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inicia el cobro de un pedido de la tienda (docs/OPENPAY.md §6.2 y §9).
 *
 * - Reserva (o renueva) las existencias del pedido: tarjeta = `minutos_reserva`; tienda/SPEI = vigencia de la
 *   referencia (`horas_vigencia_referencia`), que también es su `due_date`.
 * - Crea el `intento_pago` con `order_id = KL-{uuid}` ANTES de llamar a la pasarela. Ante timeout o error de red no
 *   reintenta a ciegas: busca el cargo por `order_id` y, si existe, lo adopta.
 * - Un cargo con tarjeta aprobado no se da por pagado con la respuesta de creación: se confirma con
 *   `ConfirmarIntentoPago` (consulta el cargo). 3D Secure devuelve la URL de autenticación del banco.
 * - Una referencia de tienda/SPEI vigente impide crear otra (evita cobros dobles); se vuelve a mostrar.
 * - Revalida las promociones del pedido (vigencia y, si su reserva venció, límites con bloqueo) antes de crear el
 *   cargo: nunca se cobra un descuento que ya no se puede respetar.
 */
class IniciarPagoPedido
{
    /** Monto máximo por cargo en tienda: $29,999.99 MXN (docs/OPENPAY.md §4.1). */
    public const int MAXIMO_TIENDA_CENTAVOS = 2_999_999;

    public function __construct(
        private readonly PasarelaPagos $pasarela,
        private readonly ReservarExistenciasPedido $reservas,
        private readonly ConfirmarIntentoPago $confirmar,
        private readonly PromocionesPedidoTienda $promociones,
    ) {}

    /**
     * @param  array{token_id?: string|null, device_session_id?: string|null}  $tarjeta
     *
     * @throws ValidationException
     */
    public function ejecutar(Pedido $pedido, MetodoIntentoPago $metodo, string $ipCliente, string $urlRegreso, array $tarjeta = []): IntentoPago
    {
        $configuracion = ConfiguracionPasarela::vigente();
        $this->validar($pedido, $metodo, $configuracion);

        $vigente = $this->referenciaVigente($pedido);

        if ($vigente !== null) {
            return $vigente;
        }

        $esReferencia = $metodo !== MetodoIntentoPago::Tarjeta;
        $venceEn = $esReferencia
            ? CarbonImmutable::now()->addHours($configuracion->horasVigenciaReferencia())
            : CarbonImmutable::now()->addMinutes($configuracion->minutosReserva());

        $intento = DB::transaction(function () use ($pedido, $metodo, $ipCliente, $esReferencia, $venceEn): IntentoPago {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->promociones->revalidar($pedido);
            $this->reservas->ejecutar($pedido, $venceEn);
            $uuid = (string) Str::uuid();

            return IntentoPago::query()->forceCreate([
                'uuid' => $uuid,
                'pedido_id' => $pedido->id,
                'pasarela' => PasarelaPago::from($this->pasarela->nombre()),
                'metodo' => $metodo,
                'orden_id_pasarela' => 'KL-'.$uuid,
                'estado' => EstadoIntentoPago::Pendiente,
                'monto_centavos' => $pedido->total_centavos,
                'moneda' => 'MXN',
                'usa_3ds' => false,
                'vence_en' => $esReferencia ? $venceEn : null,
                'ip_cliente' => mb_substr($ipCliente, 0, 45),
            ]);
        });

        $cargo = $this->crearCargo($intento, $pedido, $metodo, $configuracion, $ipCliente, $urlRegreso, $tarjeta, $venceEn);
        $this->registrarRespuesta($intento, $cargo);

        if ($cargo->estado === EstadoCargoPasarela::Completado) {
            // La respuesta de creación no basta: se confirma consultando el cargo.
            $this->confirmar->ejecutar($intento->refresh());
        }

        return $intento->refresh();
    }

    /**
     * @throws ValidationException
     */
    private function validar(Pedido $pedido, MetodoIntentoPago $metodo, ConfiguracionPasarela $configuracion): void
    {
        if ($pedido->canal !== CanalPedido::TiendaEnLinea || $pedido->estado !== EstadoPedido::Borrador) {
            throw ValidationException::withMessages(['pedido' => 'Este pedido ya no admite pagos en línea.']);
        }

        if (in_array($pedido->estado_pago, [EstadoPagoPedido::Pagado, EstadoPagoPedido::Anticipo], true)
            || $pedido->intentosPago()->where('estado', EstadoIntentoPago::Completado)->exists()) {
            throw ValidationException::withMessages(['pedido' => 'Este pedido ya tiene un pago confirmado.']);
        }

        if (! $this->pasarela->disponible() || $configuracion->cuenta_financiera_id === null) {
            throw ValidationException::withMessages(['metodo' => 'Los pagos en línea no están disponibles por ahora.']);
        }

        if (! in_array($metodo, $configuracion->metodosHabilitados(), true)) {
            throw ValidationException::withMessages(['metodo' => 'Ese método de pago no está disponible.']);
        }

        if ($metodo === MetodoIntentoPago::Tienda && $pedido->total_centavos > self::MAXIMO_TIENDA_CENTAVOS) {
            throw ValidationException::withMessages(['metodo' => 'El pago en tienda admite hasta $29,999.99 MXN; elige otro método.']);
        }
    }

    private function referenciaVigente(Pedido $pedido): ?IntentoPago
    {
        return $pedido->intentosPago()
            ->whereIn('metodo', [MetodoIntentoPago::Tienda->value, MetodoIntentoPago::Spei->value])
            ->where('estado', EstadoIntentoPago::Pendiente)
            ->whereNotNull('id_cargo_pasarela')
            ->where('vence_en', '>', CarbonImmutable::now())
            ->latest('id')
            ->first();
    }

    /**
     * @param  array{token_id?: string|null, device_session_id?: string|null}  $tarjeta
     *
     * @throws ValidationException
     */
    private function crearCargo(IntentoPago $intento, Pedido $pedido, MetodoIntentoPago $metodo, ConfiguracionPasarela $configuracion, string $ip, string $urlRegreso, array $tarjeta, CarbonImmutable $venceEn): ResultadoCargo
    {
        $contacto = $pedido->contacto ?? [];
        $cliente = DatosClientePasarela::desdeNombreCompleto(
            (string) ($contacto['nombre'] ?? $pedido->cliente->nombre),
            (string) ($contacto['correo'] ?? $pedido->cliente->correo ?? ''),
            isset($contacto['telefono']) ? (string) $contacto['telefono'] : null,
        );
        $descripcion = "Pedido {$pedido->folio}";

        try {
            return match ($metodo) {
                MetodoIntentoPago::Tarjeta => $this->pasarela->crearCargoTarjeta(new SolicitudCargoTarjeta(
                    ordenId: $intento->orden_id_pasarela,
                    montoCentavos: $intento->monto_centavos,
                    descripcion: $descripcion,
                    tokenId: (string) ($tarjeta['token_id'] ?? ''),
                    idSesionDispositivo: (string) ($tarjeta['device_session_id'] ?? ''),
                    cliente: $cliente,
                    ipCliente: $ip,
                    usar3ds: $configuracion->usar_3ds,
                    urlRegreso: $urlRegreso,
                )),
                MetodoIntentoPago::Tienda => $this->pasarela->crearCargoTienda(new SolicitudCargoReferencia($intento->orden_id_pasarela, $intento->monto_centavos, $descripcion, $cliente, $ip, $venceEn)),
                MetodoIntentoPago::Spei => $this->pasarela->crearCargoSpei(new SolicitudCargoReferencia($intento->orden_id_pasarela, $intento->monto_centavos, $descripcion, $cliente, $ip, $venceEn)),
            };
        } catch (ErrorPasarela $error) {
            if ($error->recuperable) {
                try {
                    $adoptado = $this->pasarela->buscarCargoPorOrden($intento->orden_id_pasarela);
                } catch (ErrorPasarela) {
                    $adoptado = null;
                }

                if ($adoptado !== null) {
                    return $adoptado;
                }
            }

            $intento->forceFill([
                'estado' => $error->recuperable ? EstadoIntentoPago::Pendiente : EstadoIntentoPago::Fallido,
                'codigo_error' => $error->codigoError !== null ? mb_substr($error->codigoError, 0, 20) : null,
                'id_peticion_pasarela' => $error->idPeticion !== null ? mb_substr($error->idPeticion, 0, 64) : null,
            ])->save();

            throw ValidationException::withMessages(['pago' => $error->mensajeParaCliente()]);
        }
    }

    private function registrarRespuesta(IntentoPago $intento, ResultadoCargo $cargo): void
    {
        $estado = match ($cargo->estado) {
            EstadoCargoPasarela::PendienteCargo => EstadoIntentoPago::RequiereAutenticacion,
            EstadoCargoPasarela::Fallido => EstadoIntentoPago::Fallido,
            default => EstadoIntentoPago::Pendiente,
        };

        $intento->forceFill([
            'id_cargo_pasarela' => $cargo->idCargoPasarela !== '' ? $cargo->idCargoPasarela : null,
            'estado' => $estado,
            'usa_3ds' => $cargo->urlRedireccion3ds !== null,
            'url_redireccion_3ds' => $cargo->urlRedireccion3ds !== null ? mb_substr($cargo->urlRedireccion3ds, 0, 500) : null,
            'referencia_pago' => $cargo->referenciaPago(),
            'vence_en' => $cargo->venceEn ?? $intento->vence_en,
            'codigo_error' => $cargo->codigoError,
            'id_peticion_pasarela' => $cargo->idPeticion !== null ? mb_substr($cargo->idPeticion, 0, 64) : null,
        ])->save();
    }
}
