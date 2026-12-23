<?php

namespace App\Actions\Tienda;

use App\Actions\Catalogo\ValidarPersonalizacion;
use App\Enums\EstadoCarrito;
use App\Enums\EstadoProducto;
use App\Models\Carrito;
use App\Models\Cupon;
use App\Models\LineaCarrito;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Tienda\DisponibilidadCompra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Operaciones del carrito. El cliente solo envía variante, cantidad y respuestas de personalización: precios y
 * cargos se recalculan siempre en el servidor (`CalcularCarrito`).
 *
 * Reglas al agregar: variante activa de un producto publicado, con precio (lo «sujeto a cotización» no se vende en
 * línea), personalización válida (`ValidarPersonalizacion`), cantidad entre 1 y el máximo por línea, número máximo
 * de líneas y, si controla existencias, sin exceder el disponible. Una variante con la misma personalización suma
 * en la misma línea.
 */
class GestionarCarrito
{
    public function __construct(
        private readonly ValidarPersonalizacion $personalizacion,
        private readonly DisponibilidadCompra $disponibilidad,
    ) {}

    /**
     * Carrito activo del usuario (único). La fila del usuario se bloquea para que dos solicitudes simultáneas no
     * creen dos carritos activos.
     */
    public function carritoDeUsuario(User $usuario, bool $crear): ?Carrito
    {
        $existente = Carrito::query()->where('usuario_id', $usuario->id)->where('estado', EstadoCarrito::Activo)->latest('id')->first();

        if ($existente !== null || ! $crear) {
            return $existente;
        }

        return DB::transaction(function () use ($usuario): Carrito {
            User::query()->whereKey($usuario->id)->lockForUpdate()->first();

            return Carrito::query()->where('usuario_id', $usuario->id)->where('estado', EstadoCarrito::Activo)->latest('id')->first()
                ?? Carrito::query()->forceCreate([
                    'uuid' => (string) Str::uuid(),
                    'usuario_id' => $usuario->id,
                    'estado' => EstadoCarrito::Activo,
                    'ultima_actividad_en' => CarbonImmutable::now(),
                ]);
        });
    }

    /**
     * @param  array<int|string, mixed>  $respuestas
     *
     * @throws ValidationException
     */
    public function agregar(Carrito $carrito, VarianteProducto $variante, int $cantidad, array $respuestas = []): LineaCarrito
    {
        $this->asegurarActivo($carrito);
        $this->asegurarVendible($variante);
        $respuestas = $this->normalizarRespuestas($respuestas);
        $this->personalizacion->ejecutar($variante->producto, $respuestas);
        $huella = self::huella($respuestas);

        return DB::transaction(function () use ($carrito, $variante, $cantidad, $respuestas, $huella): LineaCarrito {
            Carrito::query()->whereKey($carrito->id)->lockForUpdate()->first();

            $linea = LineaCarrito::query()
                ->where('carrito_id', $carrito->id)
                ->where('variante_producto_id', $variante->id)
                ->where('huella_personalizacion', $huella)
                ->first();

            if ($linea === null && LineaCarrito::query()->where('carrito_id', $carrito->id)->count() >= self::lineasMaximas()) {
                throw ValidationException::withMessages(['cantidad' => 'El carrito alcanzó el máximo de '.self::lineasMaximas().' productos distintos.']);
            }

            $total = ($linea->cantidad ?? 0) + $cantidad;
            $this->asegurarCantidad($variante, $total, $this->cantidadEnOtrasLineas($carrito, $variante, $linea));

            if ($linea === null) {
                $linea = LineaCarrito::query()->forceCreate([
                    'carrito_id' => $carrito->id,
                    'variante_producto_id' => $variante->id,
                    'cantidad' => $total,
                    'personalizacion' => $respuestas === [] ? null : $respuestas,
                    'huella_personalizacion' => $huella,
                ]);
            } else {
                $linea->forceFill(['cantidad' => $total])->save();
            }

            $this->tocar($carrito);

            return $linea;
        });
    }

    /**
     * @throws ValidationException
     */
    public function actualizarCantidad(LineaCarrito $linea, int $cantidad): LineaCarrito
    {
        $carrito = $linea->carrito;
        $this->asegurarActivo($carrito);
        $variante = VarianteProducto::query()->with('producto')->findOrFail($linea->variante_producto_id);
        $this->asegurarVendible($variante);
        $this->asegurarCantidad($variante, $cantidad, $this->cantidadEnOtrasLineas($carrito, $variante, $linea));

        $linea->forceFill(['cantidad' => $cantidad])->save();
        $this->tocar($carrito);

        return $linea;
    }

    public function eliminar(LineaCarrito $linea): void
    {
        $carrito = $linea->carrito;
        $this->asegurarActivo($carrito);
        $linea->delete();
        $this->tocar($carrito);
    }

    /**
     * Mueve las líneas del carrito de invitado al del usuario. Las cantidades se suman hasta el máximo por línea;
     * las existencias se revalidan al calcular el carrito y en el checkout.
     */
    public function fusionar(Carrito $origen, Carrito $destino): void
    {
        if ($origen->is($destino)) {
            return;
        }

        DB::transaction(function () use ($origen, $destino): void {
            $origen = Carrito::query()->whereKey($origen->id)->lockForUpdate()->firstOrFail();
            Carrito::query()->whereKey($destino->id)->lockForUpdate()->first();

            if ($origen->estado !== EstadoCarrito::Activo) {
                return;
            }

            foreach ($origen->lineas()->get() as $linea) {
                $existente = LineaCarrito::query()
                    ->where('carrito_id', $destino->id)
                    ->where('variante_producto_id', $linea->variante_producto_id)
                    ->where('huella_personalizacion', $linea->huella_personalizacion)
                    ->first();

                if ($existente !== null) {
                    $existente->forceFill(['cantidad' => min(self::cantidadMaxima(), $existente->cantidad + $linea->cantidad)])->save();

                    continue;
                }

                if (LineaCarrito::query()->where('carrito_id', $destino->id)->count() < self::lineasMaximas()) {
                    $linea->forceFill(['carrito_id' => $destino->id])->save();
                }
            }

            if ($destino->codigo_cupon === null && $origen->codigo_cupon !== null) {
                $destino->forceFill(['codigo_cupon' => $origen->codigo_cupon])->save();
            }

            $origen->lineas()->delete();
            $origen->forceFill(['estado' => EstadoCarrito::Fusionado, 'ultima_actividad_en' => CarbonImmutable::now()])->save();
            $this->tocar($destino);
        });
    }

    /**
     * Guarda el cupón del carrito normalizado. Un código inexistente o inactivo se rechaza sin guardarse (mismo
     * mensaje en ambos casos para no revelar códigos); la ruta limita los intentos.
     *
     * @throws ValidationException
     */
    public function aplicarCupon(Carrito $carrito, string $codigo): void
    {
        $this->asegurarActivo($carrito);
        $normalizado = Cupon::normalizarCodigo($codigo);
        $cupon = $normalizado === '' ? null : Cupon::query()->with('promocion')->where('codigo', $normalizado)->first();

        if ($cupon === null || ! $cupon->activo || ! $cupon->promocion->activa || ! $cupon->promocion->canal_tienda_en_linea) {
            throw ValidationException::withMessages(['codigo' => 'Este cupón no existe o ya no está disponible.']);
        }

        $carrito->forceFill(['codigo_cupon' => $normalizado])->save();
        $this->tocar($carrito);
    }

    public function quitarCupon(Carrito $carrito): void
    {
        $carrito->forceFill(['codigo_cupon' => null])->save();
        $this->tocar($carrito);
    }

    /**
     * @throws ValidationException
     */
    public function asegurarVendible(VarianteProducto $variante): void
    {
        $variante->loadMissing('producto');
        $producto = $variante->producto;

        if (! $variante->activo || $variante->trashed() || $producto->estado !== EstadoProducto::Publicado || $producto->trashed()) {
            throw ValidationException::withMessages(['variante_id' => 'Este producto ya no está disponible.']);
        }

        if ($variante->precio_centavos <= 0) {
            throw ValidationException::withMessages(['variante_id' => 'Este producto se vende bajo cotización: solicita una cotización.']);
        }
    }

    /**
     * Respuestas de personalización ordenadas por id de opción, sin vacíos (entrada estable para la huella).
     *
     * @param  array<int|string, mixed>  $respuestas
     * @return array<string, mixed>
     */
    public function normalizarRespuestas(array $respuestas): array
    {
        $normalizadas = [];

        foreach ($respuestas as $clave => $valor) {
            if (is_string($valor)) {
                $valor = trim($valor);
            }

            if ($valor === null || $valor === '' || $valor === []) {
                continue;
            }

            $normalizadas[(string) $clave] = $valor;
        }

        ksort($normalizadas, SORT_NATURAL);

        return $normalizadas;
    }

    /**
     * @param  array<string, mixed>  $respuestas
     */
    public static function huella(array $respuestas): string
    {
        return hash('sha256', (string) json_encode($respuestas, JSON_UNESCAPED_UNICODE));
    }

    public static function cantidadMaxima(): int
    {
        $valor = config('pagos.carrito.cantidad_maxima_por_linea');

        return is_int($valor) && $valor > 0 ? $valor : 99;
    }

    public static function lineasMaximas(): int
    {
        $valor = config('pagos.carrito.lineas_maximas');

        return is_int($valor) && $valor > 0 ? $valor : 50;
    }

    /**
     * @throws ValidationException
     */
    private function asegurarCantidad(VarianteProducto $variante, int $cantidad, int $enOtrasLineas): void
    {
        if ($cantidad < 1 || $cantidad > self::cantidadMaxima()) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe estar entre 1 y '.self::cantidadMaxima().'.']);
        }

        $maximo = $this->disponibilidad->maximo($variante);

        if ($maximo !== null && $cantidad + $enOtrasLineas > $maximo) {
            throw ValidationException::withMessages(['cantidad' => $maximo <= 0
                ? 'Este producto está agotado.'
                : "Solo hay {$maximo} disponibles de este producto."]);
        }
    }

    /**
     * Piezas de la misma variante en otras líneas (otra personalización) del carrito.
     */
    private function cantidadEnOtrasLineas(Carrito $carrito, VarianteProducto $variante, ?LineaCarrito $excluir): int
    {
        return (int) LineaCarrito::query()
            ->where('carrito_id', $carrito->id)
            ->where('variante_producto_id', $variante->id)
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir?->id))
            ->sum('cantidad');
    }

    /**
     * @throws ValidationException
     */
    private function asegurarActivo(Carrito $carrito): void
    {
        if ($carrito->estado !== EstadoCarrito::Activo) {
            throw ValidationException::withMessages(['carrito' => 'Este carrito ya no está activo.']);
        }
    }

    private function tocar(Carrito $carrito): void
    {
        $carrito->forceFill(['ultima_actividad_en' => CarbonImmutable::now()])->save();
    }
}
