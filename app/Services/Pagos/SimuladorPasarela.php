<?php

namespace App\Services\Pagos;

use App\Enums\EstadoCargoPasarela;
use App\Enums\PasarelaPago;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use LogicException;

/**
 * ADAPTADOR DE PRUEBA — SOLO LOCAL/TESTING (docs/OPENPAY.md §9.1). Nunca cobra ni contacta a Openpay.
 *
 * Guarda los cargos simulados en la caché de la aplicación para que sobrevivan entre solicitudes. El resultado de
 * un cargo con tarjeta lo decide el token simulado que envía el checkout en modo simulado:
 * `tok_sim_aprobada` (completado), `tok_sim_rechazada` (error 3001) y `tok_sim_3ds` (requiere autenticación).
 * Tienda y SPEI nacen `in_progress` con referencias marcadas como simuladas; `simularEstado()` las paga.
 *
 * `PagosServiceProvider` solo lo enlaza en local/testing; aquí se vuelve a verificar por defensa en profundidad.
 */
class SimuladorPasarela implements PasarelaPagos
{
    public const string TOKEN_APROBADA = 'tok_sim_aprobada';

    public const string TOKEN_RECHAZADA = 'tok_sim_rechazada';

    public const string TOKEN_3DS = 'tok_sim_3ds';

    private const string PREFIJO = 'simulador_pasarela:';

    public function __construct()
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('El simulador de pagos solo existe en local y testing.');
        }
    }

    public function nombre(): string
    {
        return PasarelaPago::Simulador->value;
    }

    public function disponible(): bool
    {
        return true;
    }

    public function crearCargoTarjeta(SolicitudCargoTarjeta $solicitud): ResultadoCargo
    {
        $this->rechazarOrdenDuplicada($solicitud->ordenId);

        if ($solicitud->tokenId === self::TOKEN_RECHAZADA) {
            throw new ErrorPasarela('Tarjeta declinada (simulada).', codigoError: '3001', codigoHttp: 402, idPeticion: 'sim-'.Str::lower(Str::random(10)));
        }

        if (! in_array($solicitud->tokenId, [self::TOKEN_APROBADA, self::TOKEN_3DS], true)) {
            throw new ErrorPasarela('Token simulado no reconocido.', codigoError: '1003', codigoHttp: 422);
        }

        $id = 'sim'.Str::lower(Str::random(17));
        $requiere3ds = $solicitud->usar3ds || $solicitud->tokenId === self::TOKEN_3DS;

        return $this->guardar([
            'id' => $id,
            'order_id' => $solicitud->ordenId,
            'status' => $requiere3ds ? EstadoCargoPasarela::PendienteCargo->value : EstadoCargoPasarela::Completado->value,
            'amount_centavos' => $solicitud->montoCentavos,
            'currency' => 'MXN',
            'url_3ds' => $requiere3ds ? route('tienda.simulador-pagos.autenticacion', ['cargo' => $id]) : null,
            'url_regreso' => $solicitud->urlRegreso,
        ]);
    }

    public function crearCargoTienda(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->cargoReferencia($solicitud, [
            'referencia' => 'SIMULADA-'.strtoupper(Str::random(12)),
        ]);
    }

    public function crearCargoSpei(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->cargoReferencia($solicitud, [
            'clabe' => '000000000000000000',
            'convenio_cie' => 'SIMULADO',
            'referencia_spei' => 'SIMULADA'.strtoupper(Str::random(12)),
            'banco' => 'Banco simulado',
        ]);
    }

    public function obtenerCargo(string $idCargoPasarela): ResultadoCargo
    {
        $cargo = Cache::get(self::PREFIJO.'cargo:'.$idCargoPasarela);

        if (! is_array($cargo)) {
            throw new ErrorPasarela('El cargo simulado no existe.', codigoError: '1005', codigoHttp: 404);
        }

        return $this->resultado($cargo);
    }

    public function buscarCargoPorOrden(string $ordenId): ?ResultadoCargo
    {
        $id = Cache::get(self::PREFIJO.'orden:'.$ordenId);

        return is_string($id) ? $this->obtenerCargo($id) : null;
    }

    public function capturarCargo(string $idCargoPasarela, ?int $montoCentavos = null): ResultadoCargo
    {
        return $this->simularEstado($idCargoPasarela, EstadoCargoPasarela::Completado);
    }

    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso
    {
        $cargo = $this->obtenerCargo($idCargoPasarela);

        if ($cargo->estado !== EstadoCargoPasarela::Completado) {
            throw new ErrorPasarela('Solo se reembolsan cargos completados (simulado).', codigoError: '1001', codigoHttp: 400);
        }

        $this->simularEstado($idCargoPasarela, EstadoCargoPasarela::Reembolsado);

        return new ResultadoReembolso('simref'.Str::lower(Str::random(14)), $idCargoPasarela, $montoCentavos ?? $cargo->montoCentavos, 'completed');
    }

    /**
     * URL de regreso del comercio guardada al crear el cargo con 3DS (como `redirect_url` en Openpay).
     */
    public function urlRegreso(string $idCargoPasarela): ?string
    {
        $cargo = Cache::get(self::PREFIJO.'cargo:'.$idCargoPasarela);

        return is_array($cargo) && is_string($cargo['url_regreso'] ?? null) ? $cargo['url_regreso'] : null;
    }

    /**
     * Herramienta del simulador: cambia el estado de un cargo (pago en tienda recibido, 3DS aprobado o fallido…).
     */
    public function simularEstado(string $idCargoPasarela, EstadoCargoPasarela $estado): ResultadoCargo
    {
        return $this->alterar($idCargoPasarela, ['status' => $estado->value]);
    }

    /**
     * Herramienta del simulador para pruebas: altera campos del cargo (p. ej. `amount_centavos` o `order_id`).
     *
     * @param  array<string, mixed>  $cambios
     */
    public function alterar(string $idCargoPasarela, array $cambios): ResultadoCargo
    {
        $cargo = Cache::get(self::PREFIJO.'cargo:'.$idCargoPasarela);

        if (! is_array($cargo)) {
            throw new ErrorPasarela('El cargo simulado no existe.', codigoError: '1005', codigoHttp: 404);
        }

        return $this->guardar([...$cargo, ...$cambios]);
    }

    /**
     * @param  array<string, string>  $referencia
     */
    private function cargoReferencia(SolicitudCargoReferencia $solicitud, array $referencia): ResultadoCargo
    {
        $this->rechazarOrdenDuplicada($solicitud->ordenId);

        return $this->guardar([
            'id' => 'sim'.Str::lower(Str::random(17)),
            'order_id' => $solicitud->ordenId,
            'status' => EstadoCargoPasarela::EnProgreso->value,
            'amount_centavos' => $solicitud->montoCentavos,
            'currency' => 'MXN',
            'vence_en' => $solicitud->venceEn !== null ? CarbonImmutable::instance($solicitud->venceEn)->toIso8601String() : null,
            ...$referencia,
        ]);
    }

    private function rechazarOrdenDuplicada(string $ordenId): void
    {
        if (Cache::has(self::PREFIJO.'orden:'.$ordenId)) {
            throw new ErrorPasarela('order_id duplicado (simulado).', codigoError: '1006', codigoHttp: 409);
        }
    }

    /**
     * @param  array<string, mixed>  $cargo
     */
    private function guardar(array $cargo): ResultadoCargo
    {
        Cache::forever(self::PREFIJO.'cargo:'.$cargo['id'], $cargo);
        Cache::forever(self::PREFIJO.'orden:'.$cargo['order_id'], $cargo['id']);

        return $this->resultado($cargo);
    }

    /**
     * @param  array<string, mixed>  $cargo
     */
    private function resultado(array $cargo): ResultadoCargo
    {
        $texto = fn (string $clave): ?string => isset($cargo[$clave]) && is_scalar($cargo[$clave]) ? (string) $cargo[$clave] : null;

        return new ResultadoCargo(
            idCargoPasarela: (string) $texto('id'),
            ordenId: $texto('order_id'),
            estado: EstadoCargoPasarela::desdePasarela($texto('status')),
            montoCentavos: (int) ($cargo['amount_centavos'] ?? 0),
            moneda: (string) ($texto('currency') ?? 'MXN'),
            urlRedireccion3ds: $texto('url_3ds'),
            referenciaTienda: $texto('referencia'),
            clabe: $texto('clabe'),
            convenioCie: $texto('convenio_cie'),
            referenciaSpei: $texto('referencia_spei'),
            banco: $texto('banco'),
            venceEn: $texto('vence_en') !== null ? CarbonImmutable::parse((string) $texto('vence_en')) : null,
            idPeticion: 'sim-'.$texto('id'),
        );
    }
}
