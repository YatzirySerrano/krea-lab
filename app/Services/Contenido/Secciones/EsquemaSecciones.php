<?php

namespace App\Services\Contenido\Secciones;

use App\Enums\TipoMultimedia;
use App\Enums\TipoSeccion;
use App\Http\Requests\Admin\Contenido\ReglasContenido;
use Illuminate\Validation\Rule;

/**
 * Esquema cerrado de los `datos` de cada tipo de sección (almacenados en snake_case).
 *
 * Es la única fuente de: campos permitidos, reglas de validación y normalización. El serializador
 * (`SerializadorContenido`) los convierte al contrato `resources/js/types/contenido.ts` (camelCase).
 */
final class EsquemaSecciones
{
    /** Campos de un objeto enlace (`Enlace` del contrato). */
    public const array CAMPOS_ENLACE = ['texto', 'url'];

    /** Fuentes de productos de la sección `productos`. */
    public const array FUENTES_PRODUCTOS = ['destacados', 'coleccion', 'categoria', 'seleccion'];

    public const int MAXIMO_PRODUCTOS = 24;

    /** Campos de cada imagen de la galería. */
    public const array CAMPOS_IMAGEN_GALERIA = ['medio_id', 'pie'];

    /** Campos de cada paso de la sección de personalización. */
    public const array CAMPOS_PASO = ['titulo', 'texto'];

    public const int MAXIMO_IMAGENES_GALERIA = 5;

    public const int MAXIMO_PASOS = 6;

    /**
     * Campos permitidos por tipo y si son un enlace (para validar sus subcampos).
     *
     * @return array<string, 'texto'|'enlace'|'medio'|'entero'|'lista'|'booleano'|'imagenes'|'pasos'>
     */
    public static function campos(TipoSeccion $tipo): array
    {
        return match ($tipo) {
            TipoSeccion::Hero => ['titular' => 'texto', 'subtitulo' => 'texto', 'eslogan' => 'texto', 'cta_primario' => 'enlace', 'cta_secundario' => 'enlace', 'medio_respaldo_id' => 'medio'],
            TipoSeccion::Manifiesto => ['texto' => 'texto', 'medio_id' => 'medio'],
            TipoSeccion::IndiceLineas, TipoSeccion::Proceso => ['titulo' => 'texto'],
            TipoSeccion::Marquee => ['linea_solida' => 'texto', 'linea_contorno' => 'texto'],
            TipoSeccion::Productos => ['titulo' => 'texto', 'texto' => 'texto', 'enlace' => 'enlace', 'fuente' => 'texto', 'coleccion_id' => 'entero', 'categoria_producto_id' => 'entero', 'producto_ids' => 'lista', 'limite' => 'entero'],
            TipoSeccion::Colecciones => ['titulo' => 'texto', 'coleccion_ids' => 'lista'],
            TipoSeccion::TextoMedio => ['titulo' => 'texto', 'texto' => 'texto', 'medio_id' => 'medio', 'enlace' => 'enlace', 'barrido_laser' => 'booleano'],
            TipoSeccion::Capas => [],
            TipoSeccion::Preguntas => ['titulo' => 'texto', 'categoria' => 'texto'],
            TipoSeccion::Llamado => ['titulo' => 'texto', 'texto' => 'texto', 'cta_primario' => 'enlace', 'cta_secundario' => 'enlace'],
            TipoSeccion::TextoLargo => ['titulo' => 'texto', 'markdown' => 'texto'],
            TipoSeccion::Galeria => ['titulo' => 'texto', 'texto' => 'texto', 'imagenes' => 'imagenes', 'barrido_laser' => 'booleano'],
            TipoSeccion::Personalizacion => ['titulo' => 'texto', 'texto' => 'texto', 'pasos' => 'pasos', 'medio_id' => 'medio', 'cta_primario' => 'enlace', 'cta_secundario' => 'enlace'],
            TipoSeccion::Envios => ['titulo' => 'texto', 'texto' => 'texto', 'enlace' => 'enlace'],
        };
    }

    /**
     * Reglas de validación de los datos del tipo, con el prefijo indicado (p. ej. `datos`).
     *
     * @return array<string, array<mixed>>
     */
    public static function reglas(TipoSeccion $tipo, string $prefijo = 'datos'): array
    {
        $p = fn (string $campo): string => "{$prefijo}.{$campo}";
        $texto = fn (int $maximo, bool $requerido = false): array => ReglasContenido::textoPlano($maximo, $requerido);
        $imagen = fn (): array => ['nullable', 'integer', Rule::exists('archivos_medios', 'id')->where('tipo', TipoMultimedia::Imagen->value)];
        $medio = fn (): array => ['nullable', 'integer', Rule::exists('archivos_medios', 'id')];

        $reglas = match ($tipo) {
            TipoSeccion::Hero => [
                $p('titular') => $texto(160, true),
                $p('subtitulo') => $texto(300),
                $p('eslogan') => $texto(160),
                $p('medio_respaldo_id') => $imagen(),
            ],
            TipoSeccion::Manifiesto => [
                $p('texto') => $texto(1500, true),
                $p('medio_id') => $medio(),
            ],
            TipoSeccion::IndiceLineas, TipoSeccion::Proceso => [
                $p('titulo') => $texto(160),
            ],
            TipoSeccion::Marquee => [
                $p('linea_solida') => $texto(120, true),
                $p('linea_contorno') => $texto(120, true),
            ],
            TipoSeccion::Productos => [
                $p('titulo') => $texto(160, true),
                $p('texto') => $texto(600),
                $p('fuente') => ['required', 'string', Rule::in(self::FUENTES_PRODUCTOS)],
                $p('coleccion_id') => ['nullable', 'integer', "required_if:{$prefijo}.fuente,coleccion", Rule::exists('colecciones', 'id')->whereNull('deleted_at')],
                $p('categoria_producto_id') => ['nullable', 'integer', "required_if:{$prefijo}.fuente,categoria", Rule::exists('categorias_productos', 'id')->whereNull('deleted_at')],
                $p('producto_ids') => ['nullable', 'array', "required_if:{$prefijo}.fuente,seleccion", 'max:'.self::MAXIMO_PRODUCTOS],
                $p('producto_ids.*') => ['integer', 'distinct', Rule::exists('productos', 'id')->whereNull('deleted_at')],
                $p('limite') => ['nullable', 'integer', 'min:1', 'max:'.self::MAXIMO_PRODUCTOS],
            ],
            TipoSeccion::Colecciones => [
                $p('titulo') => $texto(160, true),
                $p('coleccion_ids') => ['nullable', 'array', 'max:12'],
                $p('coleccion_ids.*') => ['integer', 'distinct', Rule::exists('colecciones', 'id')->whereNull('deleted_at')],
            ],
            TipoSeccion::TextoMedio => [
                $p('titulo') => $texto(160, true),
                $p('texto') => $texto(2000, true),
                $p('medio_id') => $medio(),
                $p('barrido_laser') => ['boolean'],
            ],
            TipoSeccion::Capas => [],
            TipoSeccion::Preguntas => [
                $p('titulo') => $texto(160, true),
                $p('categoria') => $texto(80),
            ],
            TipoSeccion::Llamado => [
                $p('titulo') => $texto(160, true),
                $p('texto') => $texto(600),
            ],
            TipoSeccion::TextoLargo => [
                $p('titulo') => $texto(160),
                $p('markdown') => $texto(20000, true),
            ],
            TipoSeccion::Galeria => [
                $p('titulo') => $texto(160),
                $p('texto') => $texto(600),
                $p('imagenes') => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_IMAGENES_GALERIA],
                $p('imagenes.*') => ['array'],
                $p('imagenes.*.medio_id') => ['required', 'integer', 'distinct', Rule::exists('archivos_medios', 'id')->where('tipo', TipoMultimedia::Imagen->value)],
                $p('imagenes.*.pie') => $texto(200),
                $p('barrido_laser') => ['boolean'],
            ],
            TipoSeccion::Personalizacion => [
                $p('titulo') => $texto(160, true),
                $p('texto') => $texto(600),
                $p('pasos') => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_PASOS],
                $p('pasos.*') => ['array'],
                $p('pasos.*.titulo') => $texto(80, true),
                $p('pasos.*.texto') => $texto(400, true),
                $p('medio_id') => $imagen(),
            ],
            TipoSeccion::Envios => [
                $p('titulo') => $texto(160, true),
                $p('texto') => $texto(800),
            ],
        };

        foreach (self::campos($tipo) as $campo => $clase) {
            if ($clase === 'enlace') {
                $reglas[$p($campo)] = ['nullable', 'array'];
                $reglas[$p($campo).'.texto'] = ['required_with:'.$p($campo), ...array_slice(ReglasContenido::textoPlano(60), 1)];
                $reglas[$p($campo).'.url'] = ['required_with:'.$p($campo), ...array_slice(ReglasContenido::enlace(), 1)];
            }
        }

        return [$prefijo => ['present', 'array'], ...$reglas];
    }

    /**
     * Claves no permitidas en los datos recibidos (incluye subclaves de enlaces).
     *
     * @param  array<array-key, mixed>  $datos
     * @return list<string>
     */
    public static function clavesNoPermitidas(TipoSeccion $tipo, array $datos): array
    {
        $campos = self::campos($tipo);
        $sobrantes = [];

        foreach ($datos as $clave => $valor) {
            if (! is_string($clave) || ! array_key_exists($clave, $campos)) {
                $sobrantes[] = (string) $clave;

                continue;
            }

            if ($campos[$clave] === 'enlace' && is_array($valor)) {
                foreach (array_keys($valor) as $subclave) {
                    if (! in_array($subclave, self::CAMPOS_ENLACE, true)) {
                        $sobrantes[] = "{$clave}.{$subclave}";
                    }
                }
            }

            $permitidosElemento = match ($campos[$clave]) {
                'imagenes' => self::CAMPOS_IMAGEN_GALERIA,
                'pasos' => self::CAMPOS_PASO,
                default => null,
            };

            if ($permitidosElemento !== null && is_array($valor)) {
                foreach ($valor as $indice => $elemento) {
                    foreach (is_array($elemento) ? array_keys($elemento) : [] as $subclave) {
                        if (! in_array($subclave, $permitidosElemento, true)) {
                            $sobrantes[] = "{$clave}.{$indice}.{$subclave}";
                        }
                    }
                }
            }
        }

        return $sobrantes;
    }

    /**
     * Datos completos y tipados: todos los campos del tipo, con nulos donde no se capturó valor.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(TipoSeccion $tipo, array $datos): array
    {
        $normalizados = [];

        foreach (self::campos($tipo) as $campo => $clase) {
            $valor = $datos[$campo] ?? null;

            $normalizados[$campo] = match ($clase) {
                'texto' => is_string($valor) && trim($valor) !== '' ? trim($valor) : null,
                'medio', 'entero' => is_numeric($valor) ? (int) $valor : null,
                'booleano' => filter_var($valor, FILTER_VALIDATE_BOOLEAN),
                'lista' => is_array($valor) ? array_values(array_map('intval', array_filter($valor, 'is_numeric'))) : [],
                'enlace' => self::normalizarEnlace($valor),
                'imagenes' => self::normalizarImagenes($valor),
                'pasos' => self::normalizarPasos($valor),
            };
        }

        if ($tipo === TipoSeccion::Productos) {
            $normalizados['fuente'] ??= 'destacados';
            $normalizados['limite'] ??= 8;
        }

        return $normalizados;
    }

    /**
     * Efectos normalizados: solo los permitidos por el tipo, siempre booleanos.
     *
     * @param  array<array-key, mixed>  $efectos
     * @return array<string, bool>
     */
    public static function normalizarEfectos(TipoSeccion $tipo, array $efectos): array
    {
        $normalizados = [];

        foreach ($tipo->efectosPermitidos() as $efecto) {
            $normalizados[$efecto] = filter_var($efectos[$efecto] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return $normalizados;
    }

    /**
     * Imágenes de la galería: solo elementos con medio, en orden y sin repetir (máximo 5).
     *
     * @return list<array{medio_id: int, pie: string|null}>
     */
    private static function normalizarImagenes(mixed $valor): array
    {
        $imagenes = [];

        foreach (is_array($valor) ? $valor : [] as $elemento) {
            if (! is_array($elemento) || ! is_numeric($elemento['medio_id'] ?? null)) {
                continue;
            }

            $medio = (int) $elemento['medio_id'];

            if (in_array($medio, array_column($imagenes, 'medio_id'), true)) {
                continue;
            }

            $pie = is_string($elemento['pie'] ?? null) ? trim($elemento['pie']) : '';
            $imagenes[] = ['medio_id' => $medio, 'pie' => $pie === '' ? null : $pie];
        }

        return array_slice($imagenes, 0, self::MAXIMO_IMAGENES_GALERIA);
    }

    /**
     * Pasos de personalización: solo los que tienen título y texto (máximo 6).
     *
     * @return list<array{titulo: string, texto: string}>
     */
    private static function normalizarPasos(mixed $valor): array
    {
        $pasos = [];

        foreach (is_array($valor) ? $valor : [] as $elemento) {
            $titulo = is_array($elemento) && is_string($elemento['titulo'] ?? null) ? trim($elemento['titulo']) : '';
            $texto = is_array($elemento) && is_string($elemento['texto'] ?? null) ? trim($elemento['texto']) : '';

            if ($titulo !== '' && $texto !== '') {
                $pasos[] = ['titulo' => $titulo, 'texto' => $texto];
            }
        }

        return array_slice($pasos, 0, self::MAXIMO_PASOS);
    }

    /**
     * @return array{texto: string, url: string}|null
     */
    private static function normalizarEnlace(mixed $valor): ?array
    {
        if (! is_array($valor) || ! is_string($valor['texto'] ?? null) || ! is_string($valor['url'] ?? null)) {
            return null;
        }

        $texto = trim($valor['texto']);
        $url = trim($valor['url']);

        return $texto === '' || $url === '' ? null : ['texto' => $texto, 'url' => $url];
    }
}
