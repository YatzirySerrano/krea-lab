<?php

namespace App\Actions\Tienda;

use App\Enums\TipoMetodoEnvio;
use App\Models\MetodoEnvio;
use App\Models\TarifaEnvio;
use App\Models\ZonaEnvio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de métodos de envío con sus zonas y tarifas (todo capturado por el negocio en el ERP).
 * Las zonas y tarifas se sincronizan con lo enviado: las que no vienen se eliminan (ningún documento las
 * referencia; el envío del pedido copia costo y plazos). Un método de paquetería activo necesita al menos una
 * tarifa activa.
 *
 * @phpstan-type DatosTarifa array{id?: int|null, peso_minimo_gramos?: string|null, peso_maximo_gramos?: string|null, importe_minimo_centavos?: int|null, importe_maximo_centavos?: int|null, costo_centavos: int, dias_entrega_minimo?: int|null, dias_entrega_maximo?: int|null, activo: bool}
 * @phpstan-type DatosZona array{id?: int|null, nombre: string, cobertura_nacional: bool, rangos_codigo_postal: list<array{desde: string, hasta: string}>, prioridad: int, activo: bool, tarifas: list<DatosTarifa>}
 * @phpstan-type DatosMetodo array{nombre: string, clave: string, tipo: TipoMetodoEnvio, descripcion?: string|null, instrucciones?: string|null, envio_gratis_desde_centavos?: int|null, impuesto_id?: int|null, activo: bool, orden: int, zonas: list<DatosZona>}
 */
class GestionarMetodosEnvio
{
    /**
     * @param  DatosMetodo  $datos
     *
     * @throws ValidationException
     */
    public function guardar(array $datos, ?MetodoEnvio $metodo = null): MetodoEnvio
    {
        $paqueteria = $datos['tipo'] === TipoMetodoEnvio::Paqueteria;
        $tarifasActivas = collect($datos['zonas'])->filter(fn (array $z): bool => $z['activo'])->flatMap(fn (array $z): array => $z['tarifas'])->filter(fn (array $t): bool => $t['activo'])->count();

        if ($paqueteria && $datos['activo'] && $tarifasActivas === 0) {
            throw ValidationException::withMessages(['zonas' => 'Un envío a domicilio activo necesita al menos una zona con una tarifa activa.']);
        }

        return DB::transaction(function () use ($datos, $metodo, $paqueteria): MetodoEnvio {
            $metodo ??= new MetodoEnvio;
            $metodo->fill([
                'nombre' => $datos['nombre'],
                'clave' => $datos['clave'],
                'tipo' => $datos['tipo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'instrucciones' => $datos['instrucciones'] ?? null,
                'envio_gratis_desde_centavos' => $paqueteria ? ($datos['envio_gratis_desde_centavos'] ?? null) : null,
                'impuesto_id' => $datos['impuesto_id'] ?? null,
                'activo' => $datos['activo'],
                'orden' => $datos['orden'],
            ])->save();

            $zonasConservadas = [];

            foreach ($paqueteria ? $datos['zonas'] : [] as $datosZona) {
                $zona = ! empty($datosZona['id']) ? $metodo->zonas()->whereKey($datosZona['id'])->first() : null;
                $zona ??= new ZonaEnvio;
                $zona->metodo_envio_id = $metodo->id;
                $zona->fill([
                    'nombre' => $datosZona['nombre'],
                    'cobertura_nacional' => $datosZona['cobertura_nacional'],
                    'rangos_codigo_postal' => $datosZona['cobertura_nacional'] ? null : $datosZona['rangos_codigo_postal'],
                    'prioridad' => $datosZona['prioridad'],
                    'activo' => $datosZona['activo'],
                ])->save();
                $zonasConservadas[] = $zona->id;

                $tarifasConservadas = [];

                foreach ($datosZona['tarifas'] as $datosTarifa) {
                    $tarifa = ! empty($datosTarifa['id']) ? $zona->tarifas()->whereKey($datosTarifa['id'])->first() : null;
                    $tarifa ??= new TarifaEnvio;
                    $tarifa->zona_envio_id = $zona->id;
                    $tarifa->fill(array_intersect_key($datosTarifa, array_flip($tarifa->getFillable())))->save();
                    $tarifasConservadas[] = $tarifa->id;
                }

                $zona->tarifas()->whereNotIn('id', $tarifasConservadas ?: [0])->get()->each->delete();
            }

            $metodo->zonas()->whereNotIn('id', $zonasConservadas ?: [0])->get()->each(function (ZonaEnvio $zona): void {
                $zona->tarifas()->get()->each->delete();
                $zona->delete();
            });

            return $metodo;
        });
    }
}
