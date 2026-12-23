<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Enums\EstadoEnvio;
use App\Enums\EstadoPedido;
use App\Enums\TipoMetodoEnvio;
use App\Models\Envio;
use App\Models\Pedido;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Estado y guía del envío de un pedido de la tienda, con su máquina de estados.
 *
 * - Enviar o dejar listo para recoger exige un pedido confirmado (pagado); enviar exige paquetería y guía.
 * - `entregado` registra la entrega del pedido con `EntregarPedido` (reconoce la venta, descarga inventario y
 *   consume las reservas), por lo que además requiere `comercial.pedidos.entregar`.
 * - Cada cambio queda en `eventos_pedido` (visible en el ERP y el portal) y en la auditoría (`Auditable`).
 *
 * @phpstan-type DatosEnvio array{estado: EstadoEnvio, paqueteria?: string|null, numero_guia?: string|null, url_rastreo?: string|null}
 */
class ActualizarEnvio
{
    public function __construct(
        private readonly EntregarPedido $entregar,
        private readonly RegistrarEventoPedido $eventos,
    ) {}

    /**
     * @param  DatosEnvio  $datos
     *
     * @throws ValidationException
     */
    public function ejecutar(Envio $envio, array $datos, User $usuario): Envio
    {
        return DB::transaction(function () use ($envio, $datos, $usuario): Envio {
            /** @var Envio $envio */
            $envio = Envio::query()->whereKey($envio->id)->lockForUpdate()->firstOrFail();
            /** @var Pedido $pedido */
            $pedido = Pedido::query()->findOrFail($envio->pedido_id);
            $anterior = $envio->estado;
            $nuevo = $datos['estado'];
            $anterior->asegurarTransicionA($nuevo);

            $paqueteria = $datos['paqueteria'] ?? $envio->paqueteria;
            $guia = $datos['numero_guia'] ?? $envio->numero_guia;

            if (in_array($nuevo, [EstadoEnvio::Enviado, EstadoEnvio::ListoParaRecoger, EstadoEnvio::Entregado], true) && $pedido->estado !== EstadoPedido::Confirmado && $pedido->estado !== EstadoPedido::Completado) {
                throw ValidationException::withMessages(['estado' => 'El pedido aún no está confirmado (pago pendiente).']);
            }

            if ($nuevo === EstadoEnvio::Enviado && ($envio->tipo !== TipoMetodoEnvio::Paqueteria || $paqueteria === null || $paqueteria === '' || $guia === null || $guia === '')) {
                throw ValidationException::withMessages(['numero_guia' => 'Para marcar como enviado captura la paquetería y el número de guía.']);
            }

            if ($nuevo === EstadoEnvio::ListoParaRecoger && $envio->tipo !== TipoMetodoEnvio::RecogerEnTienda) {
                throw ValidationException::withMessages(['estado' => 'Solo los pedidos para recoger en tienda quedan listos para recoger.']);
            }

            $envio->forceFill([
                'estado' => $nuevo,
                'paqueteria' => $paqueteria,
                'numero_guia' => $guia,
                'url_rastreo' => $datos['url_rastreo'] ?? $envio->url_rastreo,
                'enviado_en' => $nuevo === EstadoEnvio::Enviado && $envio->enviado_en === null ? CarbonImmutable::now() : $envio->enviado_en,
                'entregado_en' => $nuevo === EstadoEnvio::Entregado ? CarbonImmutable::now() : $envio->entregado_en,
                'actualizado_por' => $usuario->id,
            ])->save();

            if ($nuevo === EstadoEnvio::Entregado && $anterior !== EstadoEnvio::Entregado && $pedido->estado === EstadoPedido::Confirmado) {
                if (! $usuario->can('comercial.pedidos.entregar')) {
                    throw ValidationException::withMessages(['estado' => 'Registrar la entrega requiere el permiso de entregar pedidos.']);
                }

                $this->entregar->ejecutar($pedido, $usuario, "envio:{$envio->id}");
            }

            if ($anterior !== $nuevo) {
                $guiaTexto = $guia !== null && $guia !== '' ? " — guía {$guia}".($paqueteria !== null ? " ({$paqueteria})" : '') : '';
                $this->eventos->ejecutar($pedido, 'envio', "Envío: {$nuevo->etiqueta()}{$guiaTexto}", $usuario, 'envio', $anterior->value, $nuevo->value);
            }

            return $envio;
        });
    }
}
