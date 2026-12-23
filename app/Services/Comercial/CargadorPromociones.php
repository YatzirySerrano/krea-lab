<?php

namespace App\Services\Comercial;

use App\Enums\AlcancePromocion;
use App\Enums\CanalPedido;
use App\Enums\EstadoUsoPromocion;
use App\Enums\TipoObjetivoPromocion;
use App\Models\AplicacionPromocion;
use App\Models\CategoriaProducto;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\Promocion;
use App\Models\UsoCupon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Carga las promociones candidatas de un canal como `PromocionEvaluable` para `MotorPromociones`: las automáticas
 * activas y vigentes y las de los cupones capturados. Calcula los usos restantes (total y por cliente) contando
 * usos no revertidos (`reservado` o `aplicado`): los de la promoción por documento distinto (venta de mostrador o
 * pedido en línea) en `aplicaciones_promocion` y los del cupón en `usos_cupon`; el restante efectivo es el menor.
 *
 * Una promoción por categorías alcanza también a sus subcategorías (todas las descendientes).
 *
 * Con `bloquear = true` (dentro de la transacción de la venta) bloquea las filas de promoción y cupón antes de
 * contar, para que dos ventas simultáneas no excedan un límite. El conteo de usos también es una lectura con
 * bloqueo: en REPEATABLE READ una lectura normal usaría la instantánea tomada antes de esperar el bloqueo y no
 * vería el uso que la otra transacción acaba de confirmar.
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
            $evaluables[$promocion->id] = $this->evaluable($promocion, null, $cliente, $bloquear);
        }

        foreach ($cupones as $cupon) {
            if (! $cupon->activo || ! $cupon->promocion->activa || isset($evaluables[$cupon->promocion_id])) {
                continue;
            }

            $evaluables[$cupon->promocion_id] = $this->evaluable($cupon->promocion, $cupon, $cliente, $bloquear);
        }

        return ['promociones' => array_values($evaluables), 'codigos_invalidos' => $invalidos];
    }

    public function evaluable(Promocion $promocion, ?Cupon $cupon, ?Cliente $cliente, bool $bloquear = false): PromocionEvaluable
    {
        $restantes = [];
        $restantesCliente = [];

        if ($promocion->limite_usos_total !== null) {
            $restantes[] = $promocion->limite_usos_total - $this->usosPromocion($promocion, null, $bloquear);
        }

        if ($promocion->limite_usos_por_cliente !== null && $cliente !== null) {
            $restantesCliente[] = $promocion->limite_usos_por_cliente - $this->usosPromocion($promocion, $cliente, $bloquear);
        }

        if ($cupon?->limite_usos !== null) {
            $restantes[] = $cupon->limite_usos - $this->usosCupon($cupon, null, $bloquear);
        }

        if ($cupon?->limite_usos_por_cliente !== null && $cliente !== null) {
            $restantesCliente[] = $cupon->limite_usos_por_cliente - $this->usosCupon($cupon, $cliente, $bloquear);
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
            objetivoIds: $this->objetivos($promocion, $tipoObjetivo),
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

    /**
     * @return list<int>
     */
    private function objetivos(Promocion $promocion, ?TipoObjetivoPromocion $tipoObjetivo): array
    {
        if ($tipoObjetivo === null) {
            return [];
        }

        $ids = array_values($promocion->reglas()->where('tipo_objetivo', $tipoObjetivo)->orderBy('objetivo_id')
            ->pluck('objetivo_id')->map(fn (mixed $id): int => (int) $id)->all());

        return $promocion->alcance === AlcancePromocion::Categorias ? $this->conDescendientes($ids) : $ids;
    }

    /**
     * Categorías indicadas más todas sus descendientes (recorrido en anchura; tolera ciclos).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function conDescendientes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $porPadre = [];

        foreach (CategoriaProducto::query()->whereNotNull('categoria_padre_id')->get(['id', 'categoria_padre_id']) as $categoria) {
            $porPadre[(int) $categoria->categoria_padre_id][] = $categoria->id;
        }

        $vistos = array_fill_keys($ids, true);
        $pendientes = $ids;

        while ($pendientes !== []) {
            $actual = array_shift($pendientes);

            foreach ($porPadre[$actual] ?? [] as $hija) {
                if (! isset($vistos[$hija])) {
                    $vistos[$hija] = true;
                    $pendientes[] = $hija;
                }
            }
        }

        $resultado = array_keys($vistos);
        sort($resultado);

        return $resultado;
    }

    private function usosPromocion(Promocion $promocion, ?Cliente $cliente = null, bool $bloquear = false): int
    {
        $base = fn (): Builder => AplicacionPromocion::query()
            ->where('promocion_id', $promocion->id)
            ->whereIn('estado', EstadoUsoPromocion::cuentanParaLimite())
            ->when($cliente, fn (Builder $q, Cliente $c) => $q->where('cliente_id', $c->id))
            ->when($bloquear, fn (Builder $q) => $q->sharedLock());

        return $base()->whereNotNull('venta_id')->distinct()->count('venta_id')
            + $base()->whereNotNull('pedido_id')->distinct()->count('pedido_id');
    }

    private function usosCupon(Cupon $cupon, ?Cliente $cliente = null, bool $bloquear = false): int
    {
        return UsoCupon::query()
            ->where('cupon_id', $cupon->id)
            ->whereIn('estado', EstadoUsoPromocion::cuentanParaLimite())
            ->when($cliente, fn (Builder $q, Cliente $c) => $q->where('cliente_id', $c->id))
            ->when($bloquear, fn (Builder $q) => $q->sharedLock())
            ->count();
    }
}
