<?php

namespace App\Services\Pagos\Openpay;

use App\Enums\EstadoCargoPasarela;
use App\Enums\PasarelaPago;
use App\Models\ConfiguracionPasarela;
use App\Services\Pagos\DatosClientePasarela;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\ResultadoCargo;
use App\Services\Pagos\ResultadoReembolso;
use App\Services\Pagos\SolicitudCargoReferencia;
use App\Services\Pagos\SolicitudCargoTarjeta;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adaptador de Openpay México con el cliente HTTP de Laravel, sin SDK (docs/OPENPAY.md §2 y §9.1).
 *
 * - Solo sandbox: la URI base es `pagos.openpay.url_sandbox`; el modo producción no está habilitado.
 * - HTTP Basic con la llave privada como usuario y contraseña vacía; `X-Forwarded-For` con la IP del cliente en
 *   todas las peticiones (antifraude).
 * - Montos: la API recibe y devuelve pesos con hasta dos decimales. Este adaptador es el único lugar donde se
 *   convierte: salida `bcdiv(centavos, 100, 2)` escrita como número JSON literal; entrada a partir del texto del
 *   JSON (`bcmul(amount, 100)`), sin pasar por `float`.
 * - Nunca registra en el log llaves, cuerpos crudos ni datos de tarjeta; solo código, estado HTTP y `request_id`.
 */
class OpenpayPasarela implements PasarelaPagos
{
    private const string MARCA_MONTO = '__monto_en_pesos__';

    public function __construct(
        private readonly ConfiguracionPasarela $configuracion,
        private readonly string $ipCliente = '127.0.0.1',
    ) {}

    public function conIp(string $ipCliente): self
    {
        return new self($this->configuracion, $ipCliente);
    }

    public function nombre(): string
    {
        return PasarelaPago::Openpay->value;
    }

    public function disponible(): bool
    {
        return $this->configuracion->modo === ConfiguracionPasarela::MODO_SANDBOX && $this->configuracion->tieneCredencialesOpenpay();
    }

    public function crearCargoTarjeta(SolicitudCargoTarjeta $solicitud): ResultadoCargo
    {
        $cuerpo = [
            'method' => 'card',
            'source_id' => $solicitud->tokenId,
            'amount' => self::MARCA_MONTO,
            'currency' => 'MXN',
            'description' => mb_substr($solicitud->descripcion, 0, 250),
            'order_id' => $solicitud->ordenId,
            'device_session_id' => $solicitud->idSesionDispositivo,
            'customer' => $this->cliente($solicitud->cliente),
        ];

        if ($solicitud->usar3ds) {
            $cuerpo['use_3d_secure'] = true;
            $cuerpo['redirect_url'] = $solicitud->urlRegreso;
        }

        return $this->resultado($this->enviar('post', '/charges', $cuerpo, $solicitud->montoCentavos, $solicitud->ipCliente));
    }

    public function crearCargoTienda(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->resultado($this->enviar('post', '/charges', $this->cuerpoReferencia('store', $solicitud), $solicitud->montoCentavos, $solicitud->ipCliente));
    }

    public function crearCargoSpei(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->resultado($this->enviar('post', '/charges', $this->cuerpoReferencia('bank_account', $solicitud), $solicitud->montoCentavos, $solicitud->ipCliente));
    }

    public function obtenerCargo(string $idCargoPasarela): ResultadoCargo
    {
        return $this->resultado($this->enviar('get', '/charges/'.rawurlencode($idCargoPasarela)));
    }

    public function buscarCargoPorOrden(string $ordenId): ?ResultadoCargo
    {
        $datos = $this->enviar('get', '/charges', consulta: ['order_id' => $ordenId]);
        $primero = array_is_list($datos) ? ($datos[0] ?? null) : null;

        return is_array($primero) ? $this->resultado($primero) : null;
    }

    public function capturarCargo(string $idCargoPasarela, ?int $montoCentavos = null): ResultadoCargo
    {
        $cuerpo = $montoCentavos !== null ? ['amount' => self::MARCA_MONTO] : [];

        return $this->resultado($this->enviar('post', '/charges/'.rawurlencode($idCargoPasarela).'/capture', $cuerpo, $montoCentavos));
    }

    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso
    {
        $cuerpo = ['description' => mb_substr($motivo, 0, 250)];

        if ($montoCentavos !== null) {
            $cuerpo['amount'] = self::MARCA_MONTO;
        }

        $datos = $this->enviar('post', '/charges/'.rawurlencode($idCargoPasarela).'/refund', $cuerpo, $montoCentavos);
        $reembolso = is_array($datos['refund'] ?? null) ? $datos['refund'] : [];

        return new ResultadoReembolso(
            idReembolsoPasarela: $this->texto($reembolso['id'] ?? null) ?? '',
            idCargoPasarela: $this->texto($datos['id'] ?? null) ?? $idCargoPasarela,
            montoCentavos: $this->centavos($reembolso['amount'] ?? $datos['amount'] ?? null),
            estado: $this->texto($reembolso['status'] ?? null) ?? '',
        );
    }

    /**
     * Pesos con dos decimales a partir de centavos (BCMath; nunca float).
     */
    public static function pesos(int $centavos): string
    {
        return bcdiv((string) $centavos, '100', 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function cuerpoReferencia(string $metodo, SolicitudCargoReferencia $solicitud): array
    {
        $cuerpo = [
            'method' => $metodo,
            'amount' => self::MARCA_MONTO,
            'currency' => 'MXN',
            'description' => mb_substr($solicitud->descripcion, 0, 250),
            'order_id' => $solicitud->ordenId,
            'customer' => $this->cliente($solicitud->cliente),
        ];

        if ($solicitud->venceEn !== null) {
            $cuerpo['due_date'] = CarbonImmutable::instance($solicitud->venceEn)->utc()->format('Y-m-d\TH:i:s');
        }

        return $cuerpo;
    }

    /**
     * @return array<string, string>
     */
    private function cliente(DatosClientePasarela $cliente): array
    {
        return array_filter([
            'name' => mb_substr($cliente->nombre, 0, 100),
            'last_name' => mb_substr($cliente->apellidos, 0, 100),
            'email' => $cliente->correo,
            'phone_number' => $cliente->telefono !== null ? preg_replace('/\D+/', '', $cliente->telefono) : null,
        ], fn (?string $valor): bool => $valor !== null && $valor !== '');
    }

    private function http(?string $ip = null): PendingRequest
    {
        $merchant = $this->configuracion->merchantId();
        $llave = $this->configuracion->llavePrivada();

        if (! $this->disponible() || $merchant === null || $llave === null) {
            throw new ErrorPasarela('Openpay no está configurado en modo sandbox.');
        }

        $base = config('pagos.openpay.url_sandbox');
        $timeout = config('pagos.openpay.timeout_segundos');

        return Http::baseUrl(rtrim(is_string($base) ? $base : '', '/').'/v1/'.rawurlencode($merchant))
            ->withBasicAuth($llave, '')
            ->withHeaders(['X-Forwarded-For' => $ip ?? $this->ipCliente])
            ->timeout(is_int($timeout) ? $timeout : 30)
            ->acceptJson();
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     * @param  array<string, string>  $consulta
     * @return array<int|string, mixed>
     *
     * @throws ErrorPasarela
     */
    private function enviar(string $verbo, string $ruta, array $cuerpo = [], ?int $montoCentavos = null, ?string $ip = null, array $consulta = []): array
    {
        $solicitud = $this->http($ip);

        try {
            if ($verbo === 'get') {
                $respuesta = $solicitud->get($ruta, $consulta);
            } else {
                $json = (string) json_encode($cuerpo === [] ? new \stdClass : $cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                if ($montoCentavos !== null) {
                    // El monto viaja como número JSON literal con dos decimales (p. ej. 1234.50), sin float.
                    $json = str_replace('"'.self::MARCA_MONTO.'"', self::pesos($montoCentavos), $json);
                }

                $respuesta = $solicitud->withBody($json, 'application/json')->post($ruta);
            }
        } catch (ConnectionException $excepcion) {
            Log::warning('Openpay: error de comunicación', ['ruta' => $ruta, 'tipo' => $excepcion::class]);

            throw new ErrorPasarela('Sin respuesta de Openpay.', recuperable: true);
        }

        return $this->decodificar($respuesta, $ruta);
    }

    /**
     * @return array<int|string, mixed>
     *
     * @throws ErrorPasarela
     */
    private function decodificar(Response $respuesta, string $ruta): array
    {
        // `amount` se conserva como texto para convertirlo a centavos sin pasar por float.
        $texto = (string) preg_replace('/"amount"\s*:\s*(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)/', '"amount":"$1"', $respuesta->body());

        try {
            $datos = json_decode($texto, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $datos = null;
        }

        if ($respuesta->failed()) {
            $datos = is_array($datos) ? $datos : [];
            $codigo = isset($datos['error_code']) && is_scalar($datos['error_code']) ? (string) $datos['error_code'] : null;
            $idPeticion = $this->texto($datos['request_id'] ?? null);

            Log::warning('Openpay: error de la API', ['ruta' => $ruta, 'http' => $respuesta->status(), 'codigo' => $codigo, 'request_id' => $idPeticion]);

            throw new ErrorPasarela(
                'Openpay rechazó la operación'.($codigo !== null ? " (código {$codigo})" : '').'.',
                codigoError: $codigo,
                codigoHttp: $respuesta->status(),
                idPeticion: $idPeticion,
                recuperable: in_array($codigo, ['1000', '1004'], true) || $respuesta->serverError(),
            );
        }

        if (! is_array($datos)) {
            throw new ErrorPasarela('Respuesta de Openpay no válida.', codigoHttp: $respuesta->status(), recuperable: true);
        }

        return $datos;
    }

    /**
     * @param  array<int|string, mixed>  $datos
     */
    private function resultado(array $datos): ResultadoCargo
    {
        $metodo = is_array($datos['payment_method'] ?? null) ? $datos['payment_method'] : [];
        $tipo = $this->texto($metodo['type'] ?? null);
        $vence = $this->texto($datos['due_date'] ?? null);

        return new ResultadoCargo(
            idCargoPasarela: $this->texto($datos['id'] ?? null) ?? '',
            ordenId: $this->texto($datos['order_id'] ?? null),
            estado: EstadoCargoPasarela::desdePasarela($this->texto($datos['status'] ?? null)),
            montoCentavos: $this->centavos($datos['amount'] ?? null),
            moneda: strtoupper($this->texto($datos['currency'] ?? null) ?? ''),
            urlRedireccion3ds: $tipo === 'redirect' ? $this->texto($metodo['url'] ?? null) : null,
            referenciaTienda: $tipo === 'store' ? $this->texto($metodo['reference'] ?? null) : null,
            urlCodigoBarras: $tipo === 'store' ? $this->texto($metodo['barcode_url'] ?? null) : null,
            clabe: $tipo === 'bank_transfer' ? $this->texto($metodo['clabe'] ?? null) : null,
            convenioCie: $tipo === 'bank_transfer' ? $this->texto($metodo['agreement'] ?? null) : null,
            referenciaSpei: $tipo === 'bank_transfer' ? $this->texto($metodo['name'] ?? null) : null,
            banco: $tipo === 'bank_transfer' ? $this->texto($metodo['bank'] ?? null) : null,
            venceEn: $vence !== null ? CarbonImmutable::parse($vence) : null,
            codigoError: isset($datos['error_code']) && is_scalar($datos['error_code']) ? (string) $datos['error_code'] : null,
            mensajeError: $this->texto($datos['error_message'] ?? null),
        );
    }

    /**
     * Centavos a partir de la representación en texto del monto en pesos.
     */
    private function centavos(mixed $monto): int
    {
        $texto = is_string($monto) || is_int($monto) ? (string) $monto : '0';

        if (! is_numeric($texto) || preg_match('/^-?\d+(\.\d+)?$/', $texto) !== 1) {
            return 0;
        }

        return (int) bcmul($texto, '100', 0);
    }

    private function texto(mixed $valor): ?string
    {
        return is_scalar($valor) && (string) $valor !== '' ? (string) $valor : null;
    }
}
