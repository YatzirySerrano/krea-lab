<?php

namespace App\Actions\Produccion;

use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPedido;
use App\Enums\OrigenOrdenProduccion;
use App\Models\Almacen;
use App\Models\EventoOrdenProduccion;
use App\Models\LineaPedido;
use App\Models\OrdenProduccion;
use App\Models\Receta;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta de órdenes de producción en `borrador` (PRODUCTION.md §1.1).
 *
 * - Desde una línea de pedido: idempotente (una línea, una OP de división 1). Bloquea la línea con `lockForUpdate`
 *   y, ante una carrera, el índice único (`linea_pedido_id`, `numero_division`) hace que la segunda solicitud
 *   devuelva la OP existente.
 * - Divisiones (`dividir`, `nuevaDivision`) exigen `produccion.ordenes.dividir` y respetan
 *   Σ comprometido de la línea ≤ cantidad de la línea (terminadas cuentan lo aprobado; canceladas y rechazadas, 0).
 * - Para inventario (`paraStock`) y retrabajo de una OP rechazada o terminada con rechazos.
 */
class CrearOrdenProduccion
{
    public function __construct(private readonly GeneradorFolios $folios) {}

    /**
     * @param  array{almacen?: Almacen|null, prioridad?: int|null, fecha_compromiso?: string|null, notas?: string|null}  $datos
     *
     * @throws ValidationException
     */
    public function desdeLineaPedido(LineaPedido $linea, User $usuario, array $datos = []): OrdenProduccion
    {
        try {
            return DB::transaction(function () use ($linea, $usuario, $datos): OrdenProduccion {
                /** @var LineaPedido $bloqueada */
                $bloqueada = LineaPedido::query()->with('pedido')->lockForUpdate()->findOrFail($linea->id);
                $existente = OrdenProduccion::query()->where('linea_pedido_id', $bloqueada->id)->where('numero_division', 1)->first();

                if ($existente !== null) {
                    return $existente;
                }

                $this->asegurarLineaFabricable($bloqueada);

                return $this->crear(OrigenOrdenProduccion::LineaPedido, $this->variante($bloqueada), Decimal::normalizar($bloqueada->cantidad), $usuario, $datos, [
                    'pedido_id' => $bloqueada->pedido_id,
                    'linea_pedido_id' => $bloqueada->id,
                    'numero_division' => 1,
                ]);
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            return OrdenProduccion::query()->where('linea_pedido_id', $linea->id)->where('numero_division', 1)->first() ?? throw $excepcion;
        }
    }

    /**
     * @param  array{prioridad?: int|null, fecha_compromiso?: string|null, notas?: string|null}  $datos
     *
     * @throws ValidationException
     */
    public function paraStock(VarianteProducto $variante, string $cantidad, Almacen $almacen, User $usuario, array $datos = []): OrdenProduccion
    {
        return DB::transaction(fn (): OrdenProduccion => $this->crear(
            OrigenOrdenProduccion::Stock, $variante, $this->cantidadPositiva($cantidad), $usuario, [...$datos, 'almacen' => $almacen],
        ));
    }

    /**
     * OP de retrabajo para reprocesar piezas rechazadas de otra OP (el producto terminado entra a inventario disponible).
     *
     * @throws ValidationException
     */
    public function retrabajo(OrdenProduccion $origen, string $cantidad, User $usuario): OrdenProduccion
    {
        $cantidad = $this->cantidadPositiva($cantidad);

        if (! in_array($origen->estado, [EstadoOrdenProduccion::Rechazada, EstadoOrdenProduccion::Terminada], true)
            || ! Decimal::esPositivo($origen->cantidad_rechazada)) {
            throw ValidationException::withMessages(['orden' => 'Solo se reprocesa una orden terminada o rechazada con piezas rechazadas.']);
        }

        if (Decimal::comparar($cantidad, $origen->cantidad_rechazada) > 0) {
            throw ValidationException::withMessages(['cantidad' => "No puedes reprocesar más de las {$origen->cantidad_rechazada} piezas rechazadas."]);
        }

        return DB::transaction(fn (): OrdenProduccion => $this->crear(
            OrigenOrdenProduccion::Retrabajo, $origen->variante, $cantidad, $usuario,
            ['almacen' => $origen->almacen, 'prioridad' => $origen->prioridad],
            ['orden_origen_id' => $origen->id],
        ));
    }

    /**
     * Separa `cantidad` de una OP en borrador en una división nueva de la misma línea (o de stock).
     *
     * @throws ValidationException
     */
    public function dividir(OrdenProduccion $orden, string $cantidad, User $usuario): OrdenProduccion
    {
        $this->asegurarPermisoDividir($usuario);
        $cantidad = $this->cantidadPositiva($cantidad);

        return DB::transaction(function () use ($orden, $cantidad, $usuario): OrdenProduccion {
            if ($orden->linea_pedido_id !== null) {
                LineaPedido::query()->lockForUpdate()->findOrFail($orden->linea_pedido_id);
            }

            /** @var OrdenProduccion $bloqueada */
            $bloqueada = OrdenProduccion::query()->lockForUpdate()->findOrFail($orden->id);

            if ($bloqueada->estado !== EstadoOrdenProduccion::Borrador) {
                throw ValidationException::withMessages(['estado' => 'Solo se divide una orden en borrador: al planificar se congelan su costo estándar y sus consumos para la cantidad original.']);
            }

            if (Decimal::comparar($cantidad, $bloqueada->cantidad_planeada) >= 0) {
                throw ValidationException::withMessages(['cantidad' => 'La división debe ser menor que la cantidad de la orden.']);
            }

            $restante = Decimal::restar($bloqueada->cantidad_planeada, $cantidad);

            $bloqueada->forceFill(['cantidad_planeada' => $restante])->save();

            return $this->crear($bloqueada->origen, $bloqueada->variante, $cantidad, $usuario, [
                'almacen' => $bloqueada->almacen, 'prioridad' => $bloqueada->prioridad,
                'fecha_compromiso' => $bloqueada->fecha_compromiso?->toDateString(), 'notas' => "División de {$bloqueada->folio}",
            ], [
                'pedido_id' => $bloqueada->pedido_id,
                'linea_pedido_id' => $bloqueada->linea_pedido_id,
                'numero_division' => $this->siguienteDivision($bloqueada),
                'orden_origen_id' => $bloqueada->orden_origen_id,
            ]);
        });
    }

    /**
     * División nueva para lo que falta de una línea (p. ej. tras un terminado parcial).
     *
     * @throws ValidationException
     */
    public function nuevaDivision(LineaPedido $linea, string $cantidad, User $usuario): OrdenProduccion
    {
        $this->asegurarPermisoDividir($usuario);
        $cantidad = $this->cantidadPositiva($cantidad);

        return DB::transaction(function () use ($linea, $cantidad, $usuario): OrdenProduccion {
            /** @var LineaPedido $bloqueada */
            $bloqueada = LineaPedido::query()->with('pedido')->lockForUpdate()->findOrFail($linea->id);
            $this->asegurarLineaFabricable($bloqueada);

            $comprometido = $this->comprometidoDeLinea($bloqueada);
            $disponible = Decimal::restar(Decimal::normalizar($bloqueada->cantidad), $comprometido);

            if (Decimal::comparar($cantidad, $disponible) > 0) {
                throw ValidationException::withMessages(['cantidad' => "La línea solo tiene {$disponible} unidades sin orden de producción."]);
            }

            $ultima = (int) OrdenProduccion::query()->where('linea_pedido_id', $bloqueada->id)->max('numero_division');

            return $this->crear(OrigenOrdenProduccion::LineaPedido, $this->variante($bloqueada), $cantidad, $usuario, [], [
                'pedido_id' => $bloqueada->pedido_id,
                'linea_pedido_id' => $bloqueada->id,
                'numero_division' => max(1, $ultima + 1),
            ]);
        });
    }

    /**
     * Σ comprometido de una línea: OP activas por su cantidad planeada, terminadas por lo aprobado.
     */
    public function comprometidoDeLinea(LineaPedido $linea): string
    {
        $total = '0';

        foreach (OrdenProduccion::query()->where('linea_pedido_id', $linea->id)->get() as $orden) {
            $cantidad = match ($orden->estado) {
                EstadoOrdenProduccion::Cancelada, EstadoOrdenProduccion::Rechazada => '0',
                EstadoOrdenProduccion::Terminada => $orden->cantidad_aprobada,
                default => $orden->cantidad_planeada,
            };
            $total = Decimal::sumar($total, $cantidad);
        }

        return $total;
    }

    /**
     * @param  array{almacen?: Almacen|null, prioridad?: int|null, fecha_compromiso?: string|null, notas?: string|null}  $datos
     * @param  array<string, mixed>  $vinculos
     */
    private function crear(OrigenOrdenProduccion $origen, VarianteProducto $variante, string $cantidad, User $usuario, array $datos, array $vinculos = []): OrdenProduccion
    {
        if ($variante->articulo_inventario_id === null) {
            throw ValidationException::withMessages(['variante' => 'La variante no controla inventario: activa su control de existencias para recibir producto terminado.']);
        }

        $receta = Receta::paraVariante($variante);

        if ($receta === null) {
            throw ValidationException::withMessages(['receta' => "«{$variante->producto->nombre}» no tiene receta activa."]);
        }

        $almacen = $datos['almacen'] ?? Almacen::query()->where('es_predeterminado', true)->where('activo', true)->first();

        if ($almacen === null) {
            throw ValidationException::withMessages(['almacen_id' => 'Indica el almacén de producción (no hay almacén predeterminado).']);
        }

        $orden = new OrdenProduccion;
        $orden->forceFill([
            'folio' => $this->folios->siguiente('orden_produccion'),
            'origen' => $origen,
            'producto_id' => $variante->producto_id,
            'variante_producto_id' => $variante->id,
            'receta_id' => $receta->id,
            'almacen_id' => $almacen->id,
            'estado' => EstadoOrdenProduccion::Borrador,
            'prioridad' => $datos['prioridad'] ?? 2,
            'fecha_compromiso' => $datos['fecha_compromiso'] ?? null,
            'cantidad_planeada' => $cantidad,
            'notas' => $datos['notas'] ?? null,
            'creado_por' => $usuario->id,
            ...$vinculos,
        ])->save();

        EventoOrdenProduccion::query()->create([
            'orden_produccion_id' => $orden->id,
            'estado_anterior' => null,
            'estado_nuevo' => EstadoOrdenProduccion::Borrador,
            'usuario_id' => $usuario->id,
            'ocurrio_en' => now(),
        ]);

        return $orden;
    }

    private function asegurarLineaFabricable(LineaPedido $linea): void
    {
        if ($linea->pedido->estado !== EstadoPedido::Confirmado) {
            throw ValidationException::withMessages(['pedido' => 'Solo se fabrican líneas de pedidos confirmados.']);
        }

        if ($linea->variante_producto_id === null) {
            throw ValidationException::withMessages(['linea' => 'La línea no corresponde a un producto.']);
        }
    }

    private function variante(LineaPedido $linea): VarianteProducto
    {
        /** @var VarianteProducto $variante */
        $variante = VarianteProducto::query()->withTrashed()->with('producto')->findOrFail($linea->variante_producto_id);

        return $variante;
    }

    private function siguienteDivision(OrdenProduccion $orden): int
    {
        if ($orden->linea_pedido_id === null) {
            return 1;
        }

        return (int) OrdenProduccion::query()->where('linea_pedido_id', $orden->linea_pedido_id)->max('numero_division') + 1;
    }

    private function cantidadPositiva(string $cantidad): string
    {
        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        return $cantidad;
    }

    private function asegurarPermisoDividir(User $usuario): void
    {
        if (! $usuario->can('produccion.ordenes.dividir')) {
            throw ValidationException::withMessages(['orden' => 'No tienes autorización para dividir órdenes de producción.']);
        }
    }
}
