<?php

namespace App\Http\Requests\Posventa;

use App\Actions\Posventa\GestionarDevoluciones;
use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Enums\MotivoDevolucion;
use App\Enums\ResolucionDevolucion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Solicitud de devolución (portal o ERP). Solo se reciben líneas y cantidades: pertenencia a la venta, cantidades
 * disponibles, ventana y regla de personalizados las valida `GestionarDevoluciones`. La autorización (permiso en el
 * ERP, propiedad de la venta en el portal) la verifica el controlador.
 *
 * @phpstan-import-type LineaSolicitud from GestionarDevoluciones
 */
class SolicitarDevolucionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'venta_id' => ['required', 'integer'],
            'motivo' => ['required', Rule::enum(MotivoDevolucion::class)],
            'descripcion' => ['required', 'string', 'max:1000'],
            'resolucion_solicitada' => ['nullable', Rule::enum(ResolucionDevolucion::class)],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.linea_venta_id' => ['required', 'integer', 'distinct'],
            'lineas.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'clave_idempotencia' => ['required', 'string', 'uuid'],
            ...GestionarEvidenciasPosventa::reglas(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lineas.required' => 'Indica al menos un producto y la cantidad a devolver.',
            'descripcion.required' => 'Describe el motivo de la devolución.',
            'clave_idempotencia.*' => 'Recarga la página e intenta de nuevo.',
            'fotos.*.image' => 'Solo se aceptan fotografías (JPG, PNG o WebP).',
            'fotos.*.max' => 'Cada fotografía debe pesar máximo '.(GestionarEvidenciasPosventa::TAMANO_MAXIMO_KB / 1024).' MB.',
        ];
    }

    /**
     * @return list<LineaSolicitud>
     */
    public function lineas(): array
    {
        /** @var list<array{linea_venta_id: int|string, cantidad: int|string|float}> $lineas */
        $lineas = array_values($this->validated('lineas'));

        return array_map(fn (array $l): array => ['linea_venta_id' => (int) $l['linea_venta_id'], 'cantidad' => (string) $l['cantidad']], $lineas);
    }

    public function motivo(): MotivoDevolucion
    {
        return MotivoDevolucion::from($this->string('motivo')->toString());
    }

    public function resolucionSolicitada(): ?ResolucionDevolucion
    {
        return $this->filled('resolucion_solicitada') ? ResolucionDevolucion::from($this->string('resolucion_solicitada')->toString()) : null;
    }

    /**
     * @return list<UploadedFile>
     */
    public function fotos(): array
    {
        $fotos = $this->file('fotos');

        return is_array($fotos) ? array_values($fotos) : [];
    }
}
