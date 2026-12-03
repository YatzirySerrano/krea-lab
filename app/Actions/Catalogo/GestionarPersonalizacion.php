<?php

namespace App\Actions\Catalogo;

use App\Enums\TipoOpcionPersonalizacion;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\ValorOpcionPersonalizacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opciones de personalización por producto y sus valores seleccionables.
 *
 * Los costos adicionales (cargos al cliente) solo llegan en `$datos` cuando el usuario puede modificar precios.
 *
 * @phpstan-type DatosValor array{id?: int|null, valor: string, color_hex?: string|null, costo_adicional_centavos?: int}
 * @phpstan-type DatosOpcion array{etiqueta: string, tipo: TipoOpcionPersonalizacion, es_obligatoria: bool, max_caracteres: int|null, costo_adicional_centavos?: int, dias_adicionales: int, instrucciones: string|null, orden: int, activo: bool, valores: list<DatosValor>}
 */
class GestionarPersonalizacion
{
    /**
     * @param  DatosOpcion  $datos
     */
    public function guardarOpcion(Producto $producto, ?OpcionPersonalizacion $opcion, array $datos): OpcionPersonalizacion
    {
        $usaValores = in_array($datos['tipo'], [TipoOpcionPersonalizacion::Seleccion, TipoOpcionPersonalizacion::Color], true);

        if ($datos['tipo'] === TipoOpcionPersonalizacion::Seleccion && $datos['valores'] === []) {
            throw ValidationException::withMessages(['valores' => 'Una opción de selección necesita al menos un valor.']);
        }

        return DB::transaction(function () use ($producto, $opcion, $datos, $usaValores): OpcionPersonalizacion {
            $opcion ??= new OpcionPersonalizacion(['producto_id' => $producto->id, 'costo_adicional_centavos' => 0]);

            $opcion->fill([
                'etiqueta' => $datos['etiqueta'],
                'tipo' => $datos['tipo'],
                'es_obligatoria' => $datos['es_obligatoria'],
                'max_caracteres' => in_array($datos['tipo'], [TipoOpcionPersonalizacion::Texto, TipoOpcionPersonalizacion::TextoLargo], true) ? $datos['max_caracteres'] : null,
                'dias_adicionales' => $datos['dias_adicionales'],
                'instrucciones' => $datos['instrucciones'],
                'orden' => $datos['orden'],
                'activo' => $datos['activo'],
            ]);

            if (array_key_exists('costo_adicional_centavos', $datos)) {
                $opcion->costo_adicional_centavos = $datos['costo_adicional_centavos'];
            }

            $opcion->save();

            $this->sincronizarValores($opcion, $usaValores ? $datos['valores'] : []);

            return $opcion;
        });
    }

    public function eliminarOpcion(OpcionPersonalizacion $opcion): void
    {
        DB::transaction(function () use ($opcion): void {
            $opcion->valores()->each(fn (ValorOpcionPersonalizacion $valor) => $valor->delete());
            $opcion->delete();
        });
    }

    /**
     * @param  list<DatosValor>  $valores
     */
    private function sincronizarValores(OpcionPersonalizacion $opcion, array $valores): void
    {
        $existentes = $opcion->valores()->get()->keyBy('id');
        $conservados = [];

        foreach ($valores as $posicion => $datos) {
            $id = $datos['id'] ?? null;
            $valor = $id !== null ? $existentes->get($id) : null;

            if ($id !== null && $valor === null) {
                throw ValidationException::withMessages(['valores' => 'Uno de los valores no pertenece a esta opción.']);
            }

            $valor ??= new ValorOpcionPersonalizacion(['opcion_personalizacion_id' => $opcion->id, 'costo_adicional_centavos' => 0]);
            $valor->fill([
                'valor' => $datos['valor'],
                'color_hex' => isset($datos['color_hex']) ? strtoupper($datos['color_hex']) : null,
                'orden' => $posicion,
            ]);

            if (array_key_exists('costo_adicional_centavos', $datos)) {
                $valor->costo_adicional_centavos = $datos['costo_adicional_centavos'];
            }

            $valor->save();
            $conservados[] = $valor->id;
        }

        $existentes->except($conservados)->each(fn (ValorOpcionPersonalizacion $valor) => $valor->delete());
    }
}
