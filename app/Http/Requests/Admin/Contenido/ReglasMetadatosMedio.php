<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Metadatos editables de un medio. El texto alternativo es obligatorio salvo en medios decorativos.
 */
final class ReglasMetadatosMedio
{
    /**
     * @return array<string, list<string>>
     */
    public static function reglas(): array
    {
        return [
            'es_decorativa' => ['boolean'],
            'texto_alternativo' => ['required_unless:es_decorativa,1,true', ...array_slice(ReglasContenido::textoPlano(300), 1)],
            'foco_x' => ['nullable', 'integer', 'min:0', 'max:100'],
            'foco_y' => ['nullable', 'integer', 'min:0', 'max:100'],
            'credito' => ReglasContenido::textoPlano(200),
            'licencia' => ReglasContenido::textoPlano(200),
        ];
    }

    /**
     * @return array{texto_alternativo: string|null, es_decorativa: bool, foco_x: int, foco_y: int, credito: string|null, licencia: string|null}
     */
    public static function datos(FormRequest $request): array
    {
        $decorativa = $request->boolean('es_decorativa');

        return [
            'texto_alternativo' => ! $decorativa && $request->filled('texto_alternativo') ? $request->string('texto_alternativo')->trim()->toString() : null,
            'es_decorativa' => $decorativa,
            'foco_x' => $request->filled('foco_x') ? $request->integer('foco_x') : 50,
            'foco_y' => $request->filled('foco_y') ? $request->integer('foco_y') : 50,
            'credito' => $request->filled('credito') ? $request->string('credito')->trim()->toString() : null,
            'licencia' => $request->filled('licencia') ? $request->string('licencia')->trim()->toString() : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return ['texto_alternativo.required_unless' => 'Describe la imagen para personas que usan lector de pantalla, o márcala como decorativa.'];
    }

    /**
     * @return array<string, string>
     */
    public static function atributos(): array
    {
        return ['texto_alternativo' => 'texto alternativo', 'foco_x' => 'punto focal horizontal', 'foco_y' => 'punto focal vertical', 'credito' => 'crédito', 'licencia' => 'licencia'];
    }
}
