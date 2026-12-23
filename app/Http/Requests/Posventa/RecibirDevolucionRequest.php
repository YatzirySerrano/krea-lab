<?php

namespace App\Http\Requests\Posventa;

use App\Actions\Posventa\GestionarDevoluciones;
use App\Enums\CondicionDevolucion;
use App\Models\Devolucion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Recepción e inspección de una devolución aprobada: cantidad recibida y condición por línea.
 *
 * @phpstan-import-type LineaInspeccion from GestionarDevoluciones
 */
class RecibirDevolucionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $devolucion = $this->route('devolucion');

        return $devolucion instanceof Devolucion && ($this->user()?->can('recibir', $devolucion) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lineas' => ['required', 'array', 'min:1'],
            'lineas.*.linea_devolucion_id' => ['required', 'integer', 'distinct'],
            'lineas.*.cantidad_recibida' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'lineas.*.condicion' => ['required', Rule::enum(CondicionDevolucion::class)],
            'lineas.*.notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<LineaInspeccion>
     */
    public function inspeccion(): array
    {
        /** @var list<array{linea_devolucion_id: int|string, cantidad_recibida: int|string|float, condicion: string, notas?: string|null}> $lineas */
        $lineas = array_values($this->validated('lineas'));

        return array_map(fn (array $l): array => [
            'linea_devolucion_id' => (int) $l['linea_devolucion_id'],
            'cantidad_recibida' => (string) $l['cantidad_recibida'],
            'condicion' => CondicionDevolucion::from($l['condicion']),
            'notas' => $l['notas'] ?? null,
        ], $lineas);
    }
}
