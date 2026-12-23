<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\PuntoVenta\CotizarVentaMostrador;
use App\Actions\PuntoVenta\RegistrarVentaMostrador;
use App\Enums\MetodoPago;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Cliente;
use App\Models\SesionCaja;
use App\Models\VarianteProducto;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Venta de mostrador (registrar) o su cotización (sin `pagos`). Importes en pesos; el servidor recalcula todo.
 * La referencia de tarjeta o transferencia nunca admite números de tarjeta (13 o más dígitos seguidos).
 *
 * @phpstan-import-type LineaMostrador from CotizarVentaMostrador
 * @phpstan-import-type PagoMostrador from RegistrarVentaMostrador
 */
class VentaMostradorRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $sesion = $this->route('sesion');

        return $sesion instanceof SesionCaja && ($this->user()?->can('vender', $sesion) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $registrar = $this->routeIs('*.ventas.store');

        return [
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->where('activo', true)],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.variante_producto_id' => ['required', 'integer', 'exists:variantes_producto,id'],
            'lineas.*.cantidad' => ['required', 'string', 'regex:/^\d{1,6}(\.\d{1,4})?$/'],
            'lineas.*.descuento' => $this->reglasPesos(false),
            'cupones' => ['nullable', 'array', 'max:5'],
            'cupones.*' => ['string', 'max:40'],
            'pagos' => [$registrar ? 'present' : 'nullable', 'array', 'max:6'],
            'pagos.*.metodo' => ['required', Rule::in([MetodoPago::Efectivo->value, MetodoPago::Tarjeta->value, MetodoPago::Transferencia->value])],
            'pagos.*.monto' => $this->reglasPesos(false),
            'pagos.*.recibido' => $this->reglasPesos(false),
            'pagos.*.referencia' => ['nullable', 'string', 'max:60', 'not_regex:/(\d[ .-]?){13,}/'],
            'clave_idempotencia' => $registrar ? $this->reglasClave() : ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.regex' => 'Captura el importe en pesos, con hasta dos decimales.',
            'lineas.*.cantidad.regex' => 'Cantidad inválida.',
            'pagos.*.referencia.not_regex' => 'No captures números de tarjeta: usa solo el número de autorización de la terminal.',
            'clave_idempotencia.*' => 'Recarga la página e intenta de nuevo.',
        ];
    }

    /**
     * @return list<LineaMostrador>
     */
    public function lineas(): array
    {
        /** @var list<array{variante_producto_id: int|string, cantidad: string, descuento?: string|null}> $lineas */
        $lineas = $this->validated('lineas');
        $variantes = VarianteProducto::query()->with('producto')->whereIn('id', array_column($lineas, 'variante_producto_id'))->get()->keyBy('id');

        return array_map(fn (array $linea): array => [
            'variante' => $variantes[(int) $linea['variante_producto_id']],
            'cantidad' => Decimal::normalizar($linea['cantidad']),
            'descuento_manual_centavos' => Importe::aCentavosOpcional($linea['descuento'] ?? null) ?? 0,
        ], $lineas);
    }

    /**
     * @return list<PagoMostrador>
     */
    public function pagos(): array
    {
        /** @var list<array{metodo: string, monto?: string|null, recibido?: string|null, referencia?: string|null}> $pagos */
        $pagos = $this->validated('pagos') ?? [];

        return array_map(fn (array $pago): array => [
            'metodo' => MetodoPago::from($pago['metodo']),
            'monto_centavos' => Importe::aCentavosOpcional($pago['monto'] ?? null),
            'recibido_centavos' => Importe::aCentavosOpcional($pago['recibido'] ?? null),
            'referencia' => isset($pago['referencia']) ? trim($pago['referencia']) : null,
        ], $pagos);
    }

    /**
     * @return list<string>
     */
    public function cupones(): array
    {
        /** @var list<string> $cupones */
        $cupones = $this->validated('cupones') ?? [];

        return $cupones;
    }

    public function cliente(): ?Cliente
    {
        return $this->filled('cliente_id') ? Cliente::query()->find($this->integer('cliente_id')) : null;
    }
}
