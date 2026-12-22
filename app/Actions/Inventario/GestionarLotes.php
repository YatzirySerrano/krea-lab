<?php

namespace App\Actions\Inventario;

use App\Models\ArticuloInventario;
use App\Models\LoteInventario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Lotes de artículos con control de lotes. Las entradas (ajustes, recepciones, conteos) indican el código del
 * lote: si no existe se registra con sus fechas; si existe se reutiliza sin sobrescribir sus datos.
 *
 * @phpstan-type DatosLote array{codigo: string, fecha_fabricacion?: string|null, fecha_caducidad?: string|null, notas?: string|null}
 */
class GestionarLotes
{
    /**
     * @param  DatosLote  $datos
     */
    public function obtenerOCrear(ArticuloInventario $articulo, array $datos): LoteInventario
    {
        if (! $articulo->controla_lotes) {
            throw ValidationException::withMessages(['lote' => 'El artículo no controla lotes.']);
        }

        $codigo = $this->normalizarCodigo($datos['codigo']);
        $existente = LoteInventario::query()->where('articulo_inventario_id', $articulo->id)->where('codigo', $codigo)->first();

        if ($existente !== null) {
            return $existente;
        }

        $this->validarFechas($datos);

        try {
            return LoteInventario::query()->create([
                'articulo_inventario_id' => $articulo->id,
                'codigo' => $codigo,
                'fecha_fabricacion' => $datos['fecha_fabricacion'] ?? null,
                'fecha_caducidad' => $datos['fecha_caducidad'] ?? null,
                'notas' => $datos['notas'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otra solicitud registró el mismo código al mismo tiempo: se reutiliza.
            return LoteInventario::query()->where('articulo_inventario_id', $articulo->id)->where('codigo', $codigo)->firstOrFail();
        }
    }

    /**
     * Lote indicado en un formulario de movimiento. En entradas se registra si no existe; en salidas debe existir.
     * Devuelve null si el artículo no controla lotes. Los errores apuntan al campo `$campo` del formulario.
     *
     * @param  array{fecha_fabricacion?: string|null, fecha_caducidad?: string|null}  $fechas
     */
    public function resolver(ArticuloInventario $articulo, ?string $codigo, bool $esEntrada, array $fechas = [], string $campo = 'lote_codigo'): ?LoteInventario
    {
        $codigo = $codigo === null ? '' : $this->normalizarCodigo($codigo);

        if (! $articulo->controla_lotes) {
            if ($codigo !== '') {
                throw ValidationException::withMessages([$campo => 'El artículo no controla lotes.']);
            }

            return null;
        }

        if ($codigo === '') {
            throw ValidationException::withMessages([$campo => 'El artículo controla lotes: indica el lote.']);
        }

        if ($esEntrada) {
            return $this->obtenerOCrear($articulo, ['codigo' => $codigo, ...$fechas]);
        }

        $lote = LoteInventario::query()->where('articulo_inventario_id', $articulo->id)->where('codigo', $codigo)->first();

        if ($lote === null) {
            throw ValidationException::withMessages([$campo => "El lote {$codigo} no existe para este artículo."]);
        }

        return $lote;
    }

    /**
     * El código no cambia (identifica el lote en movimientos y etiquetas); solo fechas y notas.
     *
     * @param  array{fecha_fabricacion?: string|null, fecha_caducidad?: string|null, notas?: string|null}  $datos
     */
    public function actualizar(LoteInventario $lote, array $datos): LoteInventario
    {
        $this->validarFechas($datos);

        $lote->update([
            'fecha_fabricacion' => $datos['fecha_fabricacion'] ?? null,
            'fecha_caducidad' => $datos['fecha_caducidad'] ?? null,
            'notas' => $datos['notas'] ?? null,
        ]);

        return $lote;
    }

    public function normalizarCodigo(string $codigo): string
    {
        return mb_strtoupper(trim($codigo));
    }

    /**
     * @param  array{fecha_fabricacion?: string|null, fecha_caducidad?: string|null}  $datos
     */
    private function validarFechas(array $datos): void
    {
        $fabricacion = $datos['fecha_fabricacion'] ?? null;
        $caducidad = $datos['fecha_caducidad'] ?? null;

        if ($fabricacion !== null && $caducidad !== null && $caducidad < $fabricacion) {
            throw ValidationException::withMessages(['fecha_caducidad' => 'La caducidad no puede ser anterior a la fabricación.']);
        }
    }
}
