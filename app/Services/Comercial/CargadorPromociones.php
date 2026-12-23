<?php

namespace App\Services\Comercial;

use App\Enums\CanalPedido;
use App\Enums\EstadoUsoPromocion;
use App\Models\AplicacionPromocion;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\Promocion;
use App\Models\UsoCupon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Carga las promociones candidatas de un canal como `PromocionEvaluable` para `MotorPromociones`: las automáticas
 * activas y vigentes y las de los cupones capturados. Calcula los usos restantes (total y por cliente) contando
 * usos no revertidos: los de la promoción por ventas distintas en `aplicaciones_promocion` y los del cupón en
 * `usos_cupon`; el restante efectivo es el menor de ambos.
 *
 * Con `bloquear = true` (dentro de la transacción de la venta) bloquea las filas de promoción y cupón antes de
 * contar, para que dos ventas simultáneas no excedan un límite.
 */
class CargadorPromociones
{
    /**
     * @param  list<string>  $codigosCupon
     * @return array{promociones: list<PromocionEvaluable>, codigos_invalidos: list<string>}
     */
    public function cargar(CanalPedido $canal, array $codigosCupon = [], ?Cliente $cliente = null, bool $bloquear = false, ?CarbonImmutable $instante = null): array
    {
        $instante ??= CarbonImmutable::now();
        $columnaCanal = $canal === CanalPedido::TiendaEnLinea ? 'canal_tienda_en_linea' : 'canal_punto_venta';
        $codigos = array_values(array_unique(array_filter(array_map(Cupon::normalizarCodigo(...), $codigosCupon), fn (string $c): bool => $c !== '')));

        $automaticas = Promocion::query()
            ->where('activa', true)
            ->where('requiere_cupon', false)
            ->where($columnaCanal, true)
            ->where('inicia_en', '<=', $instante)
            ->where(fn (Builder $q) => $q->whereNull('termina_en')->orWhere('termina_en', '>', $instante))
            ->orderBy('id')
            ->when($bloquear, fn (Builder $q) => $q->lockForUpdate())
            ->get();

        $cupones = $codigos === [] ? collect() : Cupon::query()
            ->with('promocion')
            ->whereIn('codigo', $codigos)
            ->orderBy('id')
            ->when($bloquear, fn (Builder $q) => $q->lockForUpdate())
            ->get();

        $invalidos = array_values(array_diff($codigos, $cupones->filter(fn (Cupon $c): bool => $c->activo && $c->promocion->activa)->pluck('codigo')->all()));

        if ($bloquear && $cupones->isNotEmpty()) {
            Promocion::query()->whereIn('id', $cupones->pluck('promocion_id'))->orderBy('id')->lockForUpdate()->get();
        }

        $evaluables = [];

        foreach ($automaticas as $promocion) {
            $evaluables[$promocion->id] = $this->evaluable($promocion, null, $cliente);
        }

        foreach ($cupones as $cupon) {
            if (! $cupon->activo || ! $cupon->promocion->activa || isset($evaluables[$cupon->promocion_id])) {
                continue;
            }

            $evaluables[$cupon->promocion_id] = $this->evaluable($cupon->promocion, $cupon, $cliente);
        }

        return ['promociones' => array_values($evaluables), 'codigos_invalidos' => $invalidos];
    }

    public function evaluable(Promocion $promocion, ?Cupon $cupon, ?Cliente $cliente): PromocionEvaluable
    {
        $restantes = [];
        $restantesCliente = [];

        if ($promocion->limite_usos_total !== null) {
            $restantes[] = $promocion->limite_usos_total - $this->usosPromocion($promocion);
        }

        if ($promocion->limite_usos_por_cliente !== null && $cliente !== null) {
            $restantesCliente[] = $promocion->limite_usos_por_cliente - $this->usosPromocion($promocion, $cliente);
        }

        if ($cupon?->limite_usos !== null) {
            $restantes[] = $cupon->limite_usos - $this->usosCupon($cupon);
        }

        if ($cupon?->limite_usos_por_cliente !== null && $cliente !== null) {
            $restantesCliente[] = $cupon->limite_usos_por_cliente - $this->usosCupon($cupon, $cliente);
        }

        $tipoObjetivo = $promocion->alcance->tipoObjetivo();

        return new PromocionEvaluable(
            id: $promocion->id,
            nombre: $promocion->nombre,
            tipoDescuento: $promocion->tipo_descuento,
            alcance: $promocion->alcance,
            iniciaEn: CarbonImmutable::instance($promocion->inicia_en),
            canales: $promocion->canales(),
            porcentaje: $promocion->porcentaje,
            montoCentavos: $promocion->monto_centavos,
            objetivoIds: $tipoObjetivo === null ? [] : array_values($promocion->reglas()->where('tipo_objetivo', $tipoObjetivo)->orderBy('objetivo_id')
                ->pluck('objetivo_id')->map(fn (mixed $id): int => (int) $id)->all()),
            minimoCompraCentavos: $promocion->minimo_compra_centavos,
            terminaEn: $promocion->termina_en !== null ? CarbonImmutable::instance($promocion->termina_en) : null,
            acumulable: $promocion->acumulable,
            prioridad: $promocion->prioridad,
            requiereCupon: $promocion->requiere_cupon,
            cuponId: $cupon?->id,
            codigoCupon: $cupon?->codigo,
            usosRestantes: $restantes === [] ? null : min($restantes),
            limitaPorCliente: $promocion->limite_usos_por_cliente !== null || $cupon?->limite_usos_por_cliente !== null,
            usosRestantesCliente: $restantesCliente === [] ? null : min($restantesCliente),
        );
    }

    private function usosPromocion(Promocion $promocion, ?Cliente $cliente = null): int
    {
        return AplicacionPromocion::query()
            ->where('promocion_id', $promocion->id)
            ->where('estado', EstadoUsoPromocion::Aplicado)
            ->when($cliente, fn (Builder $q, Cliente $c) => $q->where('cliente_id', $c->id))
            ->distinct()
            ->count('venta_id');
    }

    private function usosCupon(Cupon $cupon, ?Cliente $cliente = null): int
    {
        return UsoCupon::query()
            ->where('cupon_id', $cupon->id)
            ->where('estado', EstadoUsoPromocion::Aplicado)
            ->when($cliente, fn (Builder $q, Cliente $c) => $q->where('cliente_id', $c->id))
            ->count();
    }
}
