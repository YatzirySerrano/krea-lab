<?php

namespace App\Actions\Catalogo;

use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\ComponentePaquete;
use App\Models\Existencia;
use App\Models\Producto;
use App\Models\VarianteProducto;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Productos tipo paquete: un paquete agrupa variantes de otros productos con una cantidad por paquete.
 *
 * Reglas:
 * - El paquete no tiene existencias propias: sus variantes no controlan inventario.
 * - Sin ciclos: un componente no puede ser variante de otro paquete (ni del propio). Al prohibir paquetes dentro de
 *   paquetes, la relación queda en un solo nivel y no puede cerrarse un ciclo.
 * - Solo componentes vigentes: variante activa y no eliminada, de un producto no archivado.
 * - Disponibilidad = mínimo, entre componentes que controlan inventario, de ⌊(existencia − reservada) / cantidad⌋.
 *   Un componente sin control de inventario (fabricado bajo pedido) no limita; uno inactivo deja el paquete en cero.
 *
 * @phpstan-type Componente array{variante_producto_id: int, cantidad: string}
 * @phpstan-type Disponibilidad array{disponible: string|null, componentes: list<array{variante_producto_id: int, sku: string|null, nombre: string, cantidad: string, activo: bool, controla_inventario: bool, existencia: string|null, paquetes_posibles: string|null}>}
 */
class GestionarComponentesPaquete
{
    /**
     * Reemplaza los componentes del paquete.
     *
     * @param  list<Componente>  $componentes
     */
    public function sincronizar(Producto $paquete, array $componentes): void
    {
        if (! $paquete->tipo->esPaquete()) {
            throw ValidationException::withMessages(['componentes' => 'Solo los productos tipo paquete tienen componentes.']);
        }

        $ids = array_map(fn (array $c): int => $c['variante_producto_id'], $componentes);

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['componentes' => 'Cada variante solo puede aparecer una vez en el paquete.']);
        }

        DB::transaction(function () use ($paquete, $componentes): void {
            $variantes = VarianteProducto::query()
                ->with('producto')
                ->whereIn('id', array_map(fn (array $c): int => $c['variante_producto_id'], $componentes))
                ->get()
                ->keyBy('id');

            foreach ($componentes as $indice => $componente) {
                /** @var VarianteProducto|null $variante */
                $variante = $variantes->get($componente['variante_producto_id']);
                $this->validarComponente($paquete, $variante, "componentes.{$indice}.variante_producto_id");

                if (! Decimal::esPositivo(Decimal::normalizar($componente['cantidad']))) {
                    throw ValidationException::withMessages(["componentes.{$indice}.cantidad" => 'La cantidad debe ser mayor que cero.']);
                }
            }

            $actuales = $paquete->componentesPaquete()->get()->keyBy('variante_producto_id');
            $nuevos = collect($componentes)->keyBy('variante_producto_id');

            $actuales->each(function (ComponentePaquete $actual, int $varianteId) use ($nuevos): void {
                if (! $nuevos->has($varianteId)) {
                    $actual->delete();
                }
            });

            foreach ($componentes as $orden => $componente) {
                /** @var ComponentePaquete|null $actual */
                $actual = $actuales->get($componente['variante_producto_id']);
                $valores = ['cantidad' => Decimal::normalizar($componente['cantidad']), 'orden' => $orden];

                if ($actual === null) {
                    $paquete->componentesPaquete()->create(['variante_producto_id' => $componente['variante_producto_id'], ...$valores]);
                } else {
                    $actual->fill($valores);

                    if ($actual->isDirty()) {
                        $actual->save();
                    }
                }
            }
        });
    }

    /**
     * Unidades de paquete disponibles (todas las existencias o las de un almacén). `null` si ningún componente
     * controla inventario (no hay límite por existencias).
     *
     * @return Disponibilidad
     */
    public function disponibilidad(Producto $paquete, ?int $almacenId = null): array
    {
        $componentes = $paquete->componentesPaquete()
            ->with(['variante' => fn ($q) => $q->withTrashed()->with('producto:id,nombre,estado')])
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $articulos = $componentes->map(fn (ComponentePaquete $c): ?int => $c->variante?->articulo_inventario_id)->filter()->values()->all();
        $existencias = Existencia::query()
            ->whereIn('articulo_inventario_id', $articulos === [] ? [0] : $articulos)
            ->when($almacenId, fn ($q, int $id) => $q->where('almacen_id', $id))
            ->selectRaw('articulo_inventario_id, coalesce(sum(cantidad - cantidad_reservada), 0) as disponible')
            ->groupBy('articulo_inventario_id')
            ->pluck('disponible', 'articulo_inventario_id');

        $minimo = null;
        $detalle = [];

        foreach ($componentes as $componente) {
            $variante = $componente->variante;
            $activo = $variante !== null && ! $variante->trashed() && $variante->activo
                && $variante->producto !== null && $variante->producto->estado !== EstadoProducto::Archivado;
            $controla = $variante?->articulo_inventario_id !== null;
            $existencia = $controla ? Decimal::normalizar((string) ($existencias->get($variante->articulo_inventario_id) ?? '0')) : null;
            $posibles = null;

            if (! $activo) {
                $posibles = '0';
            } elseif ($existencia !== null) {
                $posibles = Decimal::comparar($existencia, '0') <= 0
                    ? '0'
                    : Decimal::dividir($existencia, Decimal::normalizar($componente->cantidad), 0); // bcdiv trunca: piso para positivos.
            }

            if ($posibles !== null && ($minimo === null || Decimal::comparar($posibles, $minimo) < 0)) {
                $minimo = $posibles;
            }

            $detalle[] = [
                'variante_producto_id' => $componente->variante_producto_id,
                'sku' => $variante?->sku,
                'nombre' => $this->nombreVariante($variante),
                'cantidad' => $componente->cantidad,
                'activo' => $activo,
                'controla_inventario' => $controla,
                'existencia' => $existencia,
                'paquetes_posibles' => $posibles,
            ];
        }

        return ['disponible' => $minimo, 'componentes' => $detalle];
    }

    /**
     * Reglas al cambiar el tipo de un producto hacia o desde «paquete».
     */
    public function validarCambioDeTipo(Producto $producto, TipoProducto $nuevo): void
    {
        if ($nuevo->esPaquete()) {
            if ($producto->variantes()->whereNotNull('articulo_inventario_id')->exists()) {
                throw ValidationException::withMessages(['tipo' => 'Un paquete no tiene existencias propias: desactiva el control de inventario de sus variantes antes de convertirlo en paquete.']);
            }

            if (ComponentePaquete::query()->whereIn('variante_producto_id', $producto->variantes()->withTrashed()->select('id'))->exists()) {
                throw ValidationException::withMessages(['tipo' => 'Sus variantes son componentes de otro paquete; un paquete no puede contener paquetes.']);
            }

            return;
        }

        if ($producto->tipo->esPaquete() && $producto->componentesPaquete()->exists()) {
            throw ValidationException::withMessages(['tipo' => 'Quita los componentes del paquete antes de cambiar su tipo.']);
        }
    }

    private function validarComponente(Producto $paquete, ?VarianteProducto $variante, string $campo): void
    {
        if ($variante === null || $variante->trashed()) {
            throw ValidationException::withMessages([$campo => 'La variante no existe.']);
        }

        if ($variante->producto_id === $paquete->id) {
            throw ValidationException::withMessages([$campo => 'Un paquete no puede contenerse a sí mismo.']);
        }

        if ($variante->producto === null || $variante->producto->tipo->esPaquete()) {
            throw ValidationException::withMessages([$campo => 'Un paquete no puede contener otro paquete.']);
        }

        if (! $variante->activo || $variante->producto->estado === EstadoProducto::Archivado) {
            throw ValidationException::withMessages([$campo => "La variante {$variante->sku} no está activa."]);
        }
    }

    private function nombreVariante(?VarianteProducto $variante): string
    {
        if ($variante === null) {
            return 'Variante eliminada';
        }

        $producto = $variante->producto->nombre ?? 'Producto';

        return $variante->nombre !== null && $variante->nombre !== '' ? "{$producto} — {$variante->nombre}" : $producto;
    }
}
