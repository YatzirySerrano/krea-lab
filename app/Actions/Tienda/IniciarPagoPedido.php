<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\RegistrarEventoPedido;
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
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Pagos\DatosClientePasarela;
use App\Services\Pagos\DiscrepanciaPagoPasarela;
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
 * - Todo se valida con el pedido bloqueado (`lockForUpdate`), así que dos envíos simultáneos no abren dos intentos:
 *   - una referencia de tienda/SPEI vigente se reutiliza (se vuelve a mostrar), nunca se crea otra;
 *   - un intento creado hace menos de `MINUTOS_EN_CURSO` (cargo en creación o tarjeta esperando 3D Secure) rechaza
 *     el nuevo pago con un mensaje claro;
 *   - un intento de tarjeta más antiguo que siga vivo (`pendiente`/`requiere_autenticacion`) se consulta antes en la
 *     pasarela y, si sigue sin pago, se marca `expirado` explícitamente (auditoría y evento del pedido) antes de abrir
 *     otro. Si después llegara a completarse, `ConfirmarIntentoPago` lo registra como cobro duplicado visible en el ERP.
 * - Revalida las promociones del pedido (vigencia y, si su reserva venció, límites con bloqueo) antes de crear el
 *   cargo: nunca se cobra un descuento que ya no se puede respetar.
 */
class IniciarPagoPedido
{
    /** Monto máximo por cargo en tienda: $29,999.99 MXN (docs/OPENPAY.md §4.1). */
    public const int MAXIMO_TIENDA_CENTAVOS = 2_999_999;

    /** Un intento más reciente que esto se considera en curso: no se abre otro. */
    public const int MINUTOS_EN_CURSO = 2;

    public function __construct(
        private readonly PasarelaPagos $pasarela,
        private readonly ReservarExistenciasPedido $reservas,
        private readonly ConfirmarIntentoPago $confirmar,
        private readonly PromocionesPedidoTienda $promociones,
        private readonly RegistrarEventoPedido $eventos,
        private readonly RegistradorAuditoria $auditoria,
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
        $this->actualizarTarjetasVivas($pedido);

        $esReferencia = $metodo !== MetodoIntentoPago::Tarjeta;
        $venceEn = $esReferencia
            ? CarbonImmutable::now()->addHours($configuracion->horasVigenciaReferencia())
            : CarbonImmutable::now()->addMinutes($configuracion->minutosReserva());

        $intento = DB::transaction(function () use ($pedido, $metodo, $ipCliente, $esReferencia, $venceEn, $configuracion): IntentoPago {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->validar($pedido, $metodo, $configuracion);

            $vigente = $this->referenciaVigente($pedido);

            if ($vigente !== null) {
                return $vigente;
            }

            $this->asegurarSinIntentoEnCurso($pedido);
            $this->expirarIntentosVivos($pedido);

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

        if (! $intento->wasRecentlyCreated) {
            return $intento;
        }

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

    /**
     * Antes del bloqueo (consulta externa): los intentos de tarjeta vivos se actualizan con la pasarela, por si el
     * cliente ya completó (o falló) la autenticación del banco.
     */
    private function actualizarTarjetasVivas(Pedido $pedido): void
    {
        $vivos = $pedido->intentosPago()
            ->where('metodo', MetodoIntentoPago::Tarjeta)
            ->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
            ->get();

        foreach ($vivos as $vivo) {
            try {
                $this->confirmar->ejecutar($vivo);
            } catch (ErrorPasarela|DiscrepanciaPagoPasarela|ValidationException) {
                // Sin respuesta confiable: se decide con el estado local dentro del bloqueo.
            }
        }
    }

    /**
     * @throws ValidationException
     */
    private function asegurarSinIntentoEnCurso(Pedido $pedido): void
    {
        $enCurso = $pedido->intentosPago()
            ->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
            ->where('created_at', '>', CarbonImmutable::now()->subMinutes(self::MINUTOS_EN_CURSO))
            ->latest('id')
            ->first();

        if ($enCurso === null) {
            return;
        }

        throw ValidationException::withMessages(['pago' => $enCurso->estado === EstadoIntentoPago::RequiereAutenticacion
            ? 'Tu pago con tarjeta espera la verificación de tu banco. Termínala o espera unos minutos para intentar de nuevo.'
            : 'Ya estamos procesando un pago de este pedido. Espera unos segundos y revisa el estado antes de intentar otra vez.']);
    }

    /**
     * Intentos vivos que ya no están en curso (tarjeta sin completar, o sin cargo creado): se expiran explícitamente
     * antes de abrir otro. `expirado → completado` sigue permitido, así que un pago tardío no se pierde.
     */
    private function expirarIntentosVivos(Pedido $pedido): void
    {
        $vivos = $pedido->intentosPago()
            ->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
            ->where(fn ($q) => $q->where('metodo', MetodoIntentoPago::Tarjeta)->orWhereNull('id_cargo_pasarela'))
            ->lockForUpdate()
            ->get();

        foreach ($vivos as $vivo) {
            $anterior = $vivo->estado;
            $vivo->forceFill(['estado' => EstadoIntentoPago::Expirado])->save();
            $this->auditoria->registrar('expirar_intento_pago', 'tienda', $vivo, ['estado' => $anterior->value], ['estado' => EstadoIntentoPago::Expirado->value], "Intento {$vivo->orden_id_pasarela} reemplazado por un nuevo intento de pago");
            $this->eventos->ejecutar($pedido, 'pago', "Intento de pago {$vivo->orden_id_pasarela} ({$vivo->metodo->etiqueta()}) sin completar: se expiró al iniciar otro pago.");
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
