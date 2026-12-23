<?php

namespace App\Actions\Catalogo;

use App\Enums\TipoArticuloInventario;
use App\Models\ArticuloInventario;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\ValorAtributo;
use App\Models\VarianteProducto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Variantes de producto: alta manual, edición, generación de combinaciones y control de inventario.
 *
 * Los campos de precio y costo solo llegan en `$datos` cuando el usuario tiene permiso para modificarlos;
 * el historial de precios lo registra el propio modelo.
 *
 * @phpstan-type DatosVariante array{nombre?: string|null, sku?: string|null, codigo_barras?: string|null, precio_centavos?: int, precio_comparacion_centavos?: int|null, costo_estimado_centavos?: int|null, peso_gramos?: string|null, largo_mm?: string|null, ancho_mm?: string|null, alto_mm?: string|null, activo?: bool, orden?: int, es_predeterminada?: bool, controla_inventario?: bool, valores?: list<int>}
 */
class GestionarVariantes
{
    public const int MAXIMO_COMBINACIONES = 200;

    private const array CAMPOS_DIRECTOS = ['nombre', 'codigo_barras', 'precio_centavos', 'precio_comparacion_centavos', 'costo_estimado_centavos', 'peso_gramos', 'largo_mm', 'ancho_mm', 'alto_mm', 'activo', 'orden'];

    public function __construct(private readonly GenerarIdentificadores $identificadores) {}

    /**
     * @param  DatosVariante  $datos
     */
    public function crear(Producto $producto, array $datos): VarianteProducto
    {
        return DB::transaction(function () use ($producto, $datos): VarianteProducto {
            $base = $this->predeterminada($producto);

            $variante = new VarianteProducto([
                'producto_id' => $producto->id,
                'precio_centavos' => $base->precio_centavos ?? 0,
                'costo_estimado_centavos' => $base?->costo_estimado_centavos,
                'orden' => (int) $producto->variantes()->max('orden') + 1,
                'activo' => true,
            ]);
            $variante->fill(array_intersect_key($datos, array_flip(self::CAMPOS_DIRECTOS)));
            $variante->sku = ($datos['sku'] ?? null) ?: $this->identificadores->sku($producto->slug.'-'.($producto->variantes()->withTrashed()->count() + 1));
            $variante->es_predeterminada = $base === null;
            $variante->save();

            $this->aplicarValores($producto, $variante, $datos['valores'] ?? []);
            $this->aplicarReglasComunes($producto, $variante, $datos);

            return $variante;
        });
    }

    /**
     * @param  DatosVariante  $datos
     */
    public function actualizar(VarianteProducto $variante, array $datos): VarianteProducto
    {
        $producto = $variante->producto;

        return DB::transaction(function () use ($producto, $variante, $datos): VarianteProducto {
            $variante->fill(array_intersect_key($datos, array_flip(self::CAMPOS_DIRECTOS)));

            if (($datos['sku'] ?? null) !== null && $datos['sku'] !== '') {
                $variante->sku = $datos['sku'];
            }

            if ($variante->es_predeterminada && ! $variante->activo) {
                throw ValidationException::withMessages(['activo' => 'La variante predeterminada no se puede desactivar; elige otra como predeterminada primero.']);
            }

            $variante->save();

            if (array_key_exists('valores', $datos)) {
                $this->aplicarValores($producto, $variante, $datos['valores']);
            }

            $this->aplicarReglasComunes($producto, $variante, $datos);

            return $variante;
        });
    }

    /**
     * Genera las combinaciones de los valores elegidos (agrupados por atributo del producto) que aún no existen.
     * Las variantes sin valores (p. ej. la predeterminada inicial) reciben las primeras combinaciones.
     *
     * @param  list<int>  $valorIds
     * @return int Número de variantes creadas o completadas.
     */
    public function generarCombinaciones(Producto $producto, array $valorIds): int
    {
        $atributoIds = $producto->atributos()->orderBy('atributo_producto.orden')->pluck('atributos.id')->map(fn (mixed $id): int => (int) $id)->all();

        /** @var Collection<int, Collection<int, ValorAtributo>> $porAtributo */
        $porAtributo = ValorAtributo::query()
            ->whereIn('id', $valorIds)
            ->whereIn('atributo_id', $atributoIds)
            ->orderBy('orden')->orderBy('id')
            ->get()
            ->groupBy('atributo_id');

        $grupos = array_values(array_filter(array_map(
            fn (int $atributoId): array => $porAtributo->get($atributoId)?->all() ?? [],
            $atributoIds,
        )));

        if ($grupos === []) {
            throw ValidationException::withMessages(['valores' => 'Elige al menos un valor de los atributos del producto.']);
        }

        $combinaciones = [[]];

        foreach ($grupos as $valores) {
            $siguientes = [];

            foreach ($combinaciones as $combinacion) {
                foreach ($valores as $valor) {
                    $siguientes[] = [...$combinacion, $valor];
                }
            }

            $combinaciones = $siguientes;

            if (count($combinaciones) > self::MAXIMO_COMBINACIONES) {
                throw ValidationException::withMessages(['valores' => 'Se generarían más de '.self::MAXIMO_COMBINACIONES.' combinaciones; reduce la selección.']);
            }
        }

        return DB::transaction(function () use ($producto, $combinaciones): int {
            $existentes = $producto->variantes()->with('valoresAtributo:id')->get();
            /** @var array<string, true> $claves */
            $claves = [];

            foreach ($existentes as $existente) {
                $clave = $this->claveCombinacion($existente->valoresAtributo->modelKeys());

                if ($clave !== '') {
                    $claves[$clave] = true;
                }
            }

            $sinValores = $existentes->filter(fn (VarianteProducto $variante): bool => $variante->valoresAtributo->isEmpty())->values();
            $base = $this->predeterminada($producto);
            $orden = (int) $producto->variantes()->max('orden');
            $creadas = 0;

            foreach ($combinaciones as $combinacion) {
                $ids = array_map(fn (ValorAtributo $valor): int => $valor->id, $combinacion);
                $clave = $this->claveCombinacion($ids);

                if (isset($claves[$clave])) {
                    continue;
                }

                $nombre = implode(' / ', array_map(fn (ValorAtributo $valor): string => $valor->valor, $combinacion));
                $variante = $sinValores->shift();

                if ($variante instanceof VarianteProducto) {
                    $variante->fill(['nombre' => $variante->nombre ?? $nombre])->save();
                } else {
                    $sufijo = implode('-', array_map(fn (ValorAtributo $valor): string => $valor->slug, $combinacion));
                    $variante = VarianteProducto::query()->create([
                        'producto_id' => $producto->id,
                        'sku' => $this->identificadores->sku(($base->sku ?? $producto->slug).'-'.$sufijo),
                        'nombre' => mb_substr($nombre, 0, 160),
                        'precio_centavos' => $base->precio_centavos ?? 0,
                        'costo_estimado_centavos' => $base?->costo_estimado_centavos,
                        'peso_gramos' => $base?->peso_gramos,
                        'largo_mm' => $base?->largo_mm,
                        'ancho_mm' => $base?->ancho_mm,
                        'alto_mm' => $base?->alto_mm,
                        'es_predeterminada' => $base === null,
                        'activo' => true,
                        'orden' => ++$orden,
                    ]);
                    $base ??= $variante;
                }

                $variante->valoresAtributo()->sync($ids);
                $claves[$clave] = true;
                $creadas++;
            }

            return $creadas;
        });
    }

    /**
     * Reemplaza los atributos del producto. No permite quitar atributos cuyos valores usan las variantes.
     *
     * @param  list<int>  $atributoIds
     */
    public function sincronizarAtributos(Producto $producto, array $atributoIds): void
    {
        $atributoIds = array_values(array_unique($atributoIds));

        $enUso = DB::table('valor_atributo_variante')
            ->join('variantes_producto', 'variantes_producto.id', '=', 'valor_atributo_variante.variante_producto_id')
            ->join('valores_atributo', 'valores_atributo.id', '=', 'valor_atributo_variante.valor_atributo_id')
            ->where('variantes_producto.producto_id', $producto->id)
            ->whereNull('variantes_producto.deleted_at')
            ->whereNotIn('valores_atributo.atributo_id', $atributoIds === [] ? [0] : $atributoIds)
            ->exists();

        if ($enUso) {
            throw ValidationException::withMessages(['atributos' => 'No puedes quitar un atributo que usan las variantes del producto.']);
        }

        $producto->atributos()->sync(collect($atributoIds)->mapWithKeys(fn (int $id, int $posicion): array => [$id => ['orden' => $posicion]])->all());
    }

    /**
     * Crea (o reactiva) el artículo de inventario de la variante, o lo desvincula si no tiene historial.
     */
    public function establecerControlInventario(VarianteProducto $variante, bool $controla): void
    {
        $articulo = $variante->articulo;

        if ($controla && $variante->producto?->tipo->esPaquete()) {
            throw ValidationException::withMessages([
                'controla_inventario' => 'Un paquete no tiene existencias propias: su disponibilidad sale de sus componentes.',
            ]);
        }

        if ($controla) {
            if ($articulo === null) {
                $articulo = ArticuloInventario::query()->create([
                    'tipo' => TipoArticuloInventario::VarianteProducto,
                    'unidad_medida_id' => $this->unidadPiezaId(),
                    'activo' => true,
                ]);
                $variante->articulo_inventario_id = $articulo->id;
                $variante->save();
            } elseif (! $articulo->activo) {
                $articulo->update(['activo' => true]);
            }

            return;
        }

        if ($articulo === null) {
            return;
        }

        if ($articulo->movimientos()->exists() || $articulo->existencias()->exists()) {
            throw ValidationException::withMessages([
                'controla_inventario' => 'La variante ya tiene movimientos de inventario; no se puede dejar de controlar. Desactiva la variante si ya no se vende.',
            ]);
        }

        $variante->articulo_inventario_id = null;
        $variante->save();
        $articulo->delete();
    }

    public function unidadPiezaId(): int
    {
        $id = UnidadMedida::query()->where('clave', 'pza')->value('id');

        if (! is_numeric($id)) {
            throw ValidationException::withMessages(['controla_inventario' => 'Falta la unidad de medida «Pieza» (pza) en los catálogos.']);
        }

        return (int) $id;
    }

    public function predeterminada(Producto $producto): ?VarianteProducto
    {
        return $producto->variantes()->orderByDesc('es_predeterminada')->orderBy('orden')->orderBy('id')->first();
    }

    /**
     * @param  DatosVariante  $datos
     */
    private function aplicarReglasComunes(Producto $producto, VarianteProducto $variante, array $datos): void
    {
        if (($datos['es_predeterminada'] ?? false) === true && ! $variante->es_predeterminada) {
            if (! $variante->activo) {
                throw ValidationException::withMessages(['es_predeterminada' => 'Activa la variante antes de hacerla predeterminada.']);
            }

            $producto->variantes()->whereKeyNot($variante->id)->where('es_predeterminada', true)->each(
                fn (VarianteProducto $otra) => $otra->update(['es_predeterminada' => false]),
            );
            $variante->update(['es_predeterminada' => true]);
        }

        if (array_key_exists('controla_inventario', $datos)) {
            $this->establecerControlInventario($variante, (bool) $datos['controla_inventario']);
        }
    }

    /**
     * @param  list<int>  $valorIds
     */
    private function aplicarValores(Producto $producto, VarianteProducto $variante, array $valorIds): void
    {
        $valorIds = array_values(array_unique($valorIds));

        if ($valorIds !== []) {
            $atributosProducto = $producto->atributos()->pluck('atributos.id')->map(fn (mixed $id): int => (int) $id)->all();
            $valores = ValorAtributo::query()->whereIn('id', $valorIds)->get(['id', 'atributo_id']);

            if ($valores->count() !== count($valorIds) || $valores->contains(fn (ValorAtributo $valor): bool => ! in_array($valor->atributo_id, $atributosProducto, true))) {
                throw ValidationException::withMessages(['valores' => 'Los valores deben pertenecer a los atributos asignados al producto.']);
            }

            if ($valores->pluck('atributo_id')->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['valores' => 'Elige un solo valor por atributo.']);
            }

            $clave = $this->claveCombinacion($valorIds);
            $duplicada = $producto->variantes()->whereKeyNot($variante->id)->with('valoresAtributo:id')->get()
                ->contains(fn (VarianteProducto $otra): bool => $this->claveCombinacion($otra->valoresAtributo->modelKeys()) === $clave);

            if ($duplicada) {
                throw ValidationException::withMessages(['valores' => 'Ya existe una variante con esa combinación de valores.']);
            }
        }

        $variante->valoresAtributo()->sync($valorIds);
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    private function claveCombinacion(array $ids): string
    {
        $ids = array_map('intval', $ids);
        sort($ids);

        return implode('-', $ids);
    }
}
