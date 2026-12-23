<?php

namespace App\Services\Tienda;

use App\Enums\TipoMetodoEnvio;
use App\Models\MetodoEnvio;
use App\Models\TarifaEnvio;
use App\Models\ZonaEnvio;

/**
 * Opciones de envío para un pedido, todas configuradas en el ERP (sin tarifas en código).
 *
 * - Recoger en tienda: sin costo y sin dirección.
 * - Paquetería: requiere código postal. Gana la primera zona activa (por prioridad) que lo contiene; de sus tarifas
 *   activas que aplican al peso y al importe se toma la más barata. Si el peso del pedido no se conoce (alguna
 *   variante sin peso) solo se consideran tarifas sin límites de peso. Sin tarifa aplicable, el método no se ofrece.
 * - Envío gratis: si el importe de productos alcanza `envio_gratis_desde_centavos`, el costo es 0.
 *
 * @phpstan-type OpcionEnvio array{metodo: MetodoEnvio, id: int, nombre: string, tipo: string, descripcion: string|null, instrucciones: string|null, requiereDireccion: bool, costoCentavos: int, gratis: bool, diasEntregaMinimo: int|null, diasEntregaMaximo: int|null}
 */
class CotizadorEnvios
{
    /**
     * @return list<OpcionEnvio>
     */
    public function opciones(?string $codigoPostal, int $importeProductosCentavos, string $pesoGramos, bool $pesoCompleto): array
    {
        $metodos = MetodoEnvio::query()->where('activo', true)->orderBy('orden')->orderBy('id')->get();
        $opciones = [];

        foreach ($metodos as $metodo) {
            $opcion = $this->opcion($metodo, $codigoPostal, $importeProductosCentavos, $pesoGramos, $pesoCompleto);

            if ($opcion !== null) {
                $opciones[] = $opcion;
            }
        }

        return $opciones;
    }

    /**
     * @return OpcionEnvio|null
     */
    public function opcion(MetodoEnvio $metodo, ?string $codigoPostal, int $importeProductosCentavos, string $pesoGramos, bool $pesoCompleto): ?array
    {
        if (! $metodo->activo) {
            return null;
        }

        $costo = 0;
        $diasMinimo = null;
        $diasMaximo = null;

        if ($metodo->tipo === TipoMetodoEnvio::Paqueteria) {
            if ($codigoPostal === null || preg_match('/^\d{5}$/', $codigoPostal) !== 1) {
                return null;
            }

            $tarifa = $this->tarifa($metodo, $codigoPostal, $importeProductosCentavos, $pesoGramos, $pesoCompleto);

            if ($tarifa === null) {
                return null;
            }

            $costo = $tarifa->costo_centavos;
            $diasMinimo = $tarifa->dias_entrega_minimo;
            $diasMaximo = $tarifa->dias_entrega_maximo;
        }

        $gratis = $costo > 0 && $metodo->envio_gratis_desde_centavos !== null && $importeProductosCentavos >= $metodo->envio_gratis_desde_centavos;

        return [
            'metodo' => $metodo,
            'id' => $metodo->id,
            'nombre' => $metodo->nombre,
            'tipo' => $metodo->tipo->value,
            'descripcion' => $metodo->descripcion,
            'instrucciones' => $metodo->instrucciones,
            'requiereDireccion' => $metodo->tipo->requiereDireccion(),
            'costoCentavos' => $gratis ? 0 : $costo,
            'gratis' => $gratis,
            'diasEntregaMinimo' => $diasMinimo,
            'diasEntregaMaximo' => $diasMaximo,
        ];
    }

    private function tarifa(MetodoEnvio $metodo, string $codigoPostal, int $importe, string $peso, bool $pesoCompleto): ?TarifaEnvio
    {
        $zona = $metodo->zonas()->where('activo', true)->orderBy('prioridad')->orderBy('id')->get()
            ->first(fn (ZonaEnvio $zona): bool => $zona->contiene($codigoPostal));

        if ($zona === null) {
            return null;
        }

        return $zona->tarifas()->where('activo', true)->orderBy('costo_centavos')->orderBy('id')->get()
            ->first(fn (TarifaEnvio $tarifa): bool => ($pesoCompleto || ($tarifa->peso_minimo_gramos === null && $tarifa->peso_maximo_gramos === null))
                && $tarifa->aplica($peso, $importe));
    }
}
