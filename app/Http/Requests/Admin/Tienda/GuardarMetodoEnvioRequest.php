<?php

namespace App\Http\Requests\Admin\Tienda;

use App\Enums\TipoMetodoEnvio;
use App\Models\MetodoEnvio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Método de envío con zonas y tarifas anidadas. Montos en centavos (el formulario convierte pesos → centavos),
 * pesos en gramos. Mínimos inclusivos, máximos exclusivos.
 */
class GuardarMetodoEnvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tienda.metodos_envio.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $metodo = $this->route('metodo');
        $id = $metodo instanceof MetodoEnvio ? $metodo->id : null;

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'clave' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('metodos_envio', 'clave')->ignore($id)],
            'tipo' => ['required', Rule::enum(TipoMetodoEnvio::class)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'instrucciones' => ['nullable', 'string', 'max:1000'],
            'envio_gratis_desde_centavos' => ['nullable', 'integer', 'min:1'],
            'impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')->where('activo', true)],
            'activo' => ['boolean'],
            'orden' => ['integer', 'min:0', 'max:999'],
            'zonas' => ['array', 'max:50'],
            'zonas.*.id' => ['nullable', 'integer'],
            'zonas.*.nombre' => ['required', 'string', 'max:120'],
            'zonas.*.cobertura_nacional' => ['boolean'],
            'zonas.*.rangos_codigo_postal' => ['array', 'max:100'],
            'zonas.*.rangos_codigo_postal.*.desde' => ['required', 'regex:/^\d{5}$/'],
            'zonas.*.rangos_codigo_postal.*.hasta' => ['required', 'regex:/^\d{5}$/'],
            'zonas.*.prioridad' => ['integer', 'min:0', 'max:999'],
            'zonas.*.activo' => ['boolean'],
            'zonas.*.tarifas' => ['array', 'max:50'],
            'zonas.*.tarifas.*.id' => ['nullable', 'integer'],
            'zonas.*.tarifas.*.peso_minimo_gramos' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'zonas.*.tarifas.*.peso_maximo_gramos' => ['nullable', 'numeric', 'gt:zonas.*.tarifas.*.peso_minimo_gramos', 'max:9999999999'],
            'zonas.*.tarifas.*.importe_minimo_centavos' => ['nullable', 'integer', 'min:0'],
            'zonas.*.tarifas.*.importe_maximo_centavos' => ['nullable', 'integer', 'min:1'],
            'zonas.*.tarifas.*.costo_centavos' => ['required', 'integer', 'min:0', 'max:100000000'],
            'zonas.*.tarifas.*.dias_entrega_minimo' => ['nullable', 'integer', 'min:0', 'max:365'],
            'zonas.*.tarifas.*.dias_entrega_maximo' => ['nullable', 'integer', 'min:0', 'max:365'],
            'zonas.*.tarifas.*.activo' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('zonas', []) as $i => $zona) {
                if (! is_array($zona)) {
                    continue;
                }

                if (empty($zona['cobertura_nacional']) && empty($zona['rangos_codigo_postal'])) {
                    $validator->errors()->add("zonas.{$i}.rangos_codigo_postal", 'Indica al menos un rango de códigos postales o marca cobertura nacional.');
                }

                foreach ((array) ($zona['rangos_codigo_postal'] ?? []) as $j => $rango) {
                    if (is_array($rango) && isset($rango['desde'], $rango['hasta']) && strcmp((string) $rango['desde'], (string) $rango['hasta']) > 0) {
                        $validator->errors()->add("zonas.{$i}.rangos_codigo_postal.{$j}.hasta", 'El código postal final debe ser mayor o igual al inicial.');
                    }
                }

                foreach ((array) ($zona['tarifas'] ?? []) as $j => $tarifa) {
                    if (! is_array($tarifa)) {
                        continue;
                    }

                    if (isset($tarifa['importe_minimo_centavos'], $tarifa['importe_maximo_centavos']) && (int) $tarifa['importe_maximo_centavos'] <= (int) $tarifa['importe_minimo_centavos']) {
                        $validator->errors()->add("zonas.{$i}.tarifas.{$j}.importe_maximo_centavos", 'El importe máximo debe ser mayor que el mínimo.');
                    }

                    if (isset($tarifa['dias_entrega_minimo'], $tarifa['dias_entrega_maximo']) && (int) $tarifa['dias_entrega_maximo'] < (int) $tarifa['dias_entrega_minimo']) {
                        $validator->errors()->add("zonas.{$i}.tarifas.{$j}.dias_entrega_maximo", 'El plazo máximo no puede ser menor que el mínimo.');
                    }
                }
            }
        }];
    }

    /**
     * @return array{nombre: string, clave: string, tipo: TipoMetodoEnvio, descripcion: string|null, instrucciones: string|null, envio_gratis_desde_centavos: int|null, impuesto_id: int|null, activo: bool, orden: int, zonas: list<array{id: int|null, nombre: string, cobertura_nacional: bool, rangos_codigo_postal: list<array{desde: string, hasta: string}>, prioridad: int, activo: bool, tarifas: list<array{id: int|null, peso_minimo_gramos: string|null, peso_maximo_gramos: string|null, importe_minimo_centavos: int|null, importe_maximo_centavos: int|null, costo_centavos: int, dias_entrega_minimo: int|null, dias_entrega_maximo: int|null, activo: bool}>}>}
     */
    public function datos(): array
    {
        $validado = $this->validated();
        $entero = fn (mixed $valor): ?int => $valor === null || $valor === '' ? null : (int) $valor;
        $decimal = fn (mixed $valor): ?string => $valor === null || $valor === '' ? null : (string) $valor;

        return [
            'nombre' => (string) $validado['nombre'],
            'clave' => (string) $validado['clave'],
            'tipo' => TipoMetodoEnvio::from((string) $validado['tipo']),
            'descripcion' => $validado['descripcion'] ?? null,
            'instrucciones' => $validado['instrucciones'] ?? null,
            'envio_gratis_desde_centavos' => $entero($validado['envio_gratis_desde_centavos'] ?? null),
            'impuesto_id' => $entero($validado['impuesto_id'] ?? null),
            'activo' => (bool) ($validado['activo'] ?? false),
            'orden' => (int) ($validado['orden'] ?? 0),
            'zonas' => array_values(array_map(fn (array $zona): array => [
                'id' => $entero($zona['id'] ?? null),
                'nombre' => (string) $zona['nombre'],
                'cobertura_nacional' => (bool) ($zona['cobertura_nacional'] ?? false),
                'rangos_codigo_postal' => array_values(array_map(fn (array $r): array => ['desde' => (string) $r['desde'], 'hasta' => (string) $r['hasta']], $zona['rangos_codigo_postal'] ?? [])),
                'prioridad' => (int) ($zona['prioridad'] ?? 0),
                'activo' => (bool) ($zona['activo'] ?? false),
                'tarifas' => array_values(array_map(fn (array $t): array => [
                    'id' => $entero($t['id'] ?? null),
                    'peso_minimo_gramos' => $decimal($t['peso_minimo_gramos'] ?? null),
                    'peso_maximo_gramos' => $decimal($t['peso_maximo_gramos'] ?? null),
                    'importe_minimo_centavos' => $entero($t['importe_minimo_centavos'] ?? null),
                    'importe_maximo_centavos' => $entero($t['importe_maximo_centavos'] ?? null),
                    'costo_centavos' => (int) $t['costo_centavos'],
                    'dias_entrega_minimo' => $entero($t['dias_entrega_minimo'] ?? null),
                    'dias_entrega_maximo' => $entero($t['dias_entrega_maximo'] ?? null),
                    'activo' => (bool) ($t['activo'] ?? false),
                ], $zona['tarifas'] ?? [])),
            ], $validado['zonas'] ?? [])),
        ];
    }
}
