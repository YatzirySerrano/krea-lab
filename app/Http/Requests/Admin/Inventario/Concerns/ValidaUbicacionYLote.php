<?php

namespace App\Http\Requests\Admin\Inventario\Concerns;

use App\Models\UbicacionAlmacen;
use Illuminate\Validation\Rule;

/**
 * Campos opcionales de ubicación interna y lote en formularios de movimientos.
 *
 * La ubicación debe pertenecer al almacén del campo indicado. El lote se captura por código: en entradas se
 * registra si no existe (con sus fechas), en salidas debe existir. La obligatoriedad del lote depende del
 * artículo y la resuelve `GestionarLotes::resolver()`.
 */
trait ValidaUbicacionYLote
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function reglasUbicacionYLote(string $campoAlmacen, string $prefijo = ''): array
    {
        return [
            "{$prefijo}ubicacion_almacen_id" => ['nullable', 'integer', $this->reglaUbicacionDe($campoAlmacen)],
            "{$prefijo}lote_codigo" => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            "{$prefijo}lote_fecha_fabricacion" => ['nullable', 'date_format:Y-m-d'],
            "{$prefijo}lote_fecha_caducidad" => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    protected function reglaUbicacionDe(string $campoAlmacen): mixed
    {
        return Rule::exists(UbicacionAlmacen::class, 'id')->where('almacen_id', (int) $this->input($campoAlmacen));
    }

    /**
     * @return array{fecha_fabricacion: string|null, fecha_caducidad: string|null}
     */
    public function fechasLote(string $prefijo = ''): array
    {
        $fabricacion = $this->input("{$prefijo}lote_fecha_fabricacion");
        $caducidad = $this->input("{$prefijo}lote_fecha_caducidad");

        return [
            'fecha_fabricacion' => is_string($fabricacion) && $fabricacion !== '' ? $fabricacion : null,
            'fecha_caducidad' => is_string($caducidad) && $caducidad !== '' ? $caducidad : null,
        ];
    }

    public function ubicacion(string $campo = 'ubicacion_almacen_id'): ?UbicacionAlmacen
    {
        $id = $this->integer($campo);

        return $id > 0 ? UbicacionAlmacen::query()->findOrFail($id) : null;
    }

    public function codigoLote(string $campo = 'lote_codigo'): ?string
    {
        $codigo = $this->input($campo);

        return is_string($codigo) && trim($codigo) !== '' ? trim($codigo) : null;
    }
}
