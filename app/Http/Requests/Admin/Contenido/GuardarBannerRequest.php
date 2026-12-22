<?php

namespace App\Http\Requests\Admin\Contenido;

use App\Support\Formato;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Anuncio de la tienda. La vigencia se captura en hora comercial y se guarda en UTC.
 */
class GuardarBannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.banners.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'texto' => ReglasContenido::textoPlano(200, true),
            'enlace_texto' => [...ReglasContenido::textoPlano(60), 'required_with:enlace_url'],
            'enlace_url' => [...ReglasContenido::enlace(), 'required_with:enlace_texto'],
            'inicia_en' => ['nullable', 'date'],
            'termina_en' => ['nullable', 'date', 'after:inicia_en'],
            'visible' => ['boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array{texto: string, enlace_texto: string|null, enlace_url: string|null, inicia_en: Carbon|null, termina_en: Carbon|null, visible: bool, orden: int}
     */
    public function datos(): array
    {
        $fecha = fn (string $campo): ?Carbon => $this->filled($campo)
            ? Carbon::parse($this->string($campo)->toString(), Formato::zonaHoraria())->utc()
            : null;

        return [
            'texto' => $this->string('texto')->trim()->toString(),
            'enlace_texto' => $this->filled('enlace_texto') ? $this->string('enlace_texto')->trim()->toString() : null,
            'enlace_url' => $this->filled('enlace_url') ? $this->string('enlace_url')->trim()->toString() : null,
            'inicia_en' => $fecha('inicia_en'),
            'termina_en' => $fecha('termina_en'),
            'visible' => $this->boolean('visible', true),
            'orden' => $this->integer('orden'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasContenido::mensajes(), 'enlace_url.regex' => 'Usa una ruta interna (/catalogo), un enlace https, mailto: o tel:.', 'termina_en.after' => 'La fecha de término debe ser posterior al inicio.'];
    }
}
