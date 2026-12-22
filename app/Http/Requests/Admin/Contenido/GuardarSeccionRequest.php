<?php

namespace App\Http\Requests\Admin\Contenido;

use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use App\Models\SeccionContenido;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta y edición de una sección. Las reglas de `datos` dependen del tipo (`EsquemaSecciones`) y cualquier
 * campo o efecto no declarado para el tipo se rechaza explícitamente (no se descarta en silencio).
 */
class GuardarSeccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.paginas.editar') ?? false;
    }

    public function tipo(): ?TipoSeccion
    {
        $seccion = $this->route('seccion');

        if ($seccion instanceof SeccionContenido) {
            return $seccion->tipo;
        }

        return TipoSeccion::tryFrom($this->string('tipo')->toString());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tipo = $this->tipo();
        $esAlta = ! $this->route('seccion') instanceof SeccionContenido;

        $reglas = [
            'tipo' => $esAlta ? ['required', Rule::enum(TipoSeccion::class)] : ['prohibited'],
            'variante' => ['required', 'string', Rule::in($tipo?->variantes() ?? [])],
            'ancla' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'superficie' => ['required', Rule::enum(SuperficieSeccion::class)],
            'efectos' => ['present', 'array'],
            'efectos.*' => ['boolean'],
            'visible' => ['boolean'],
        ];

        if ($tipo === null) {
            return $reglas;
        }

        return [...$reglas, ...EsquemaSecciones::reglas($tipo)];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $tipo = $this->tipo();

            if ($tipo === null) {
                return;
            }

            $datos = $this->input('datos');

            if (is_array($datos)) {
                foreach (EsquemaSecciones::clavesNoPermitidas($tipo, $datos) as $clave) {
                    $validator->errors()->add("datos.{$clave}", "El campo «{$clave}» no está permitido en una sección de tipo {$tipo->etiqueta()}.");
                }
            }

            $efectos = $this->input('efectos');

            if (is_array($efectos)) {
                foreach (array_keys($efectos) as $efecto) {
                    if (! in_array($efecto, $tipo->efectosPermitidos(), true)) {
                        $validator->errors()->add("efectos.{$efecto}", "El efecto «{$efecto}» no está disponible para este tipo de sección.");
                    }
                }
            }
        }];
    }

    /**
     * @return array{variante: string, ancla: string|null, superficie: string, efectos: array<array-key, mixed>, datos: array<string, mixed>, visible: bool}
     */
    public function valores(): array
    {
        /** @var array<array-key, mixed> $efectos */
        $efectos = (array) $this->input('efectos', []);
        /** @var array<string, mixed> $datos */
        $datos = (array) $this->input('datos', []);

        return [
            'variante' => $this->string('variante')->toString(),
            'ancla' => $this->filled('ancla') ? $this->string('ancla')->toString() : null,
            'superficie' => $this->string('superficie')->toString(),
            'efectos' => $efectos,
            'datos' => $datos,
            'visible' => $this->boolean('visible', true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ReglasContenido::mensajes(),
            'ancla.regex' => 'Usa solo minúsculas, números y guiones.',
            'regex' => 'Usa una ruta interna (/catalogo), un enlace https, mailto: o tel:.',
            'tipo.prohibited' => 'El tipo de una sección no se puede cambiar; crea una nueva.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'datos.titular' => 'titular', 'datos.subtitulo' => 'subtítulo', 'datos.eslogan' => 'eslogan',
            'datos.texto' => 'texto', 'datos.titulo' => 'título', 'datos.markdown' => 'texto',
            'datos.linea_solida' => 'línea sólida', 'datos.linea_contorno' => 'línea de contorno',
            'datos.fuente' => 'origen de productos', 'datos.coleccion_id' => 'colección', 'datos.categoria_producto_id' => 'categoría',
            'datos.producto_ids' => 'productos', 'datos.limite' => 'cantidad de productos', 'datos.categoria' => 'categoría',
        ];
    }
}
