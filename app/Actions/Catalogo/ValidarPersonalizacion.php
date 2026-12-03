<?php

namespace App\Actions\Catalogo;

use App\Enums\TipoOpcionPersonalizacion;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\ValorOpcionPersonalizacion;
use Illuminate\Validation\ValidationException;

/**
 * Valida las respuestas de personalización de un producto (carrito, cotización, pedido) y calcula el cargo y
 * los días adicionales. Solo considera opciones activas del producto.
 *
 * Entrada: arreglo indexado por id de opción. Para `seleccion` (y `color` con valores definidos) la respuesta es el id
 * del valor; para `color` libre, un hexadecimal `#RRGGBB`; para `archivo`, la referencia del archivo ya almacenado.
 *
 * @phpstan-type RespuestaValidada array{opcion_id: int, etiqueta: string, tipo: string, valor: string, valor_opcion_id: int|null, costo_adicional_centavos: int, dias_adicionales: int}
 * @phpstan-type ResultadoPersonalizacion array{valores: list<RespuestaValidada>, costo_adicional_centavos: int, dias_adicionales: int}
 */
class ValidarPersonalizacion
{
    public const int MAXIMO_TEXTO_CORTO = 255;

    public const int MAXIMO_TEXTO_LARGO = 2000;

    /**
     * @param  array<int|string, mixed>  $respuestas
     * @return ResultadoPersonalizacion
     *
     * @throws ValidationException
     */
    public function ejecutar(Producto $producto, array $respuestas): array
    {
        $opciones = $producto->opcionesPersonalizacion()
            ->where('activo', true)
            ->with('valores')
            ->orderBy('orden')->orderBy('id')
            ->get()
            ->keyBy('id');

        $errores = [];

        foreach (array_keys($respuestas) as $clave) {
            if (! is_numeric($clave) || ! $opciones->has((int) $clave)) {
                $errores["personalizacion.{$clave}"] = 'La opción de personalización no existe para este producto.';
            }
        }

        $validadas = [];
        $costo = 0;
        $dias = 0;

        foreach ($opciones as $opcion) {
            $respuesta = $this->normalizar($respuestas[$opcion->id] ?? null);
            $campo = "personalizacion.{$opcion->id}";

            if ($respuesta === false) {
                $errores[$campo] = "La respuesta de «{$opcion->etiqueta}» no es válida.";

                continue;
            }

            if ($respuesta === null) {
                if ($opcion->es_obligatoria) {
                    $errores[$campo] = "«{$opcion->etiqueta}» es obligatoria.";
                }

                continue;
            }

            $resultado = $this->validarRespuesta($opcion, $respuesta);

            if (is_string($resultado)) {
                $errores[$campo] = $resultado;

                continue;
            }

            [$texto, $valorElegido] = $resultado;
            $costoOpcion = $opcion->costo_adicional_centavos + ($valorElegido->costo_adicional_centavos ?? 0);

            $validadas[] = [
                'opcion_id' => $opcion->id,
                'etiqueta' => $opcion->etiqueta,
                'tipo' => $opcion->tipo->value,
                'valor' => $texto,
                'valor_opcion_id' => $valorElegido?->id,
                'costo_adicional_centavos' => $costoOpcion,
                'dias_adicionales' => $opcion->dias_adicionales,
            ];
            $costo += $costoOpcion;
            $dias += $opcion->dias_adicionales;
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return ['valores' => $validadas, 'costo_adicional_centavos' => $costo, 'dias_adicionales' => $dias];
    }

    /**
     * Devuelve el texto recortado, `null` si está vacío o `false` si el tipo no es escalar.
     */
    private function normalizar(mixed $respuesta): string|null|false
    {
        if ($respuesta === null) {
            return null;
        }

        if (is_int($respuesta)) {
            $respuesta = (string) $respuesta;
        }

        if (! is_string($respuesta)) {
            return false;
        }

        $respuesta = trim(str_replace("\r\n", "\n", $respuesta));

        return $respuesta === '' ? null : $respuesta;
    }

    /**
     * @return array{0: string, 1: ValorOpcionPersonalizacion|null}|string Texto y valor elegido, o el mensaje de error.
     */
    private function validarRespuesta(OpcionPersonalizacion $opcion, string $respuesta): array|string
    {
        $etiqueta = $opcion->etiqueta;

        switch ($opcion->tipo) {
            case TipoOpcionPersonalizacion::Texto:
            case TipoOpcionPersonalizacion::TextoLargo:
                $maximo = $opcion->max_caracteres
                    ?? ($opcion->tipo === TipoOpcionPersonalizacion::Texto ? self::MAXIMO_TEXTO_CORTO : self::MAXIMO_TEXTO_LARGO);

                if ($opcion->tipo === TipoOpcionPersonalizacion::Texto && str_contains($respuesta, "\n")) {
                    return "«{$etiqueta}» debe ser una sola línea.";
                }

                if (mb_strlen($respuesta) > $maximo) {
                    return "«{$etiqueta}» admite como máximo {$maximo} caracteres.";
                }

                return [$respuesta, null];

            case TipoOpcionPersonalizacion::Numero:
                if (strlen($respuesta) > 20 || ! preg_match('/^-?\d+(\.\d+)?$/', $respuesta)) {
                    return "«{$etiqueta}» debe ser un número.";
                }

                return [$respuesta, null];

            case TipoOpcionPersonalizacion::Archivo:
                if (mb_strlen($respuesta) > 255) {
                    return "La referencia del archivo de «{$etiqueta}» no es válida.";
                }

                return [$respuesta, null];

            case TipoOpcionPersonalizacion::Color:
                if ($opcion->valores->isEmpty()) {
                    if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $respuesta)) {
                        return "«{$etiqueta}» debe ser un color hexadecimal (#RRGGBB).";
                    }

                    return [strtoupper($respuesta), null];
                }

                return $this->valorDeLista($opcion, $respuesta);

            case TipoOpcionPersonalizacion::Seleccion:
                return $this->valorDeLista($opcion, $respuesta);
        }
    }

    /**
     * @return array{0: string, 1: ValorOpcionPersonalizacion}|string
     */
    private function valorDeLista(OpcionPersonalizacion $opcion, string $respuesta): array|string
    {
        $valor = ctype_digit($respuesta) ? $opcion->valores->firstWhere('id', (int) $respuesta) : null;

        if (! $valor instanceof ValorOpcionPersonalizacion) {
            return "Elige un valor válido para «{$opcion->etiqueta}».";
        }

        return [$valor->valor, $valor];
    }
}
