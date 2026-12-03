<?php

namespace App\Actions\Catalogo;

use App\Enums\TipoAtributo;
use App\Models\Atributo;
use App\Models\ValorAtributo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atributos de variantes (talla, color…) y sus valores.
 */
class GestionarAtributos
{
    public function __construct(private readonly GenerarIdentificadores $identificadores) {}

    /**
     * @param  array{nombre: string, slug: string|null, tipo: TipoAtributo, orden: int}  $datos
     */
    public function guardar(?Atributo $atributo, array $datos): Atributo
    {
        $atributo ??= new Atributo;

        if ($atributo->exists && $atributo->tipo !== $datos['tipo'] && $datos['tipo'] === TipoAtributo::Color
            && $atributo->valores()->whereNull('color_hex')->exists()) {
            throw ValidationException::withMessages(['tipo' => 'Asigna un color a todos los valores antes de cambiar el atributo a tipo color.']);
        }

        $atributo->fill([
            'nombre' => $datos['nombre'],
            'slug' => $datos['slug'] ?? ($atributo->exists ? $atributo->slug : $this->identificadores->slug('atributos', $datos['nombre'], longitudMaxima: 100)),
            'tipo' => $datos['tipo'],
            'orden' => $datos['orden'],
        ])->save();

        return $atributo;
    }

    public function eliminar(Atributo $atributo): void
    {
        if (DB::table('atributo_producto')->where('atributo_id', $atributo->id)->exists()) {
            throw ValidationException::withMessages(['atributo' => 'El atributo está asignado a productos; quítalo de ellos antes de eliminarlo.']);
        }

        if ($this->valoresEnUso($atributo->valores()->pluck('id')->all())) {
            throw ValidationException::withMessages(['atributo' => 'Hay variantes que usan valores de este atributo.']);
        }

        DB::transaction(function () use ($atributo): void {
            $atributo->valores()->each(fn (ValorAtributo $valor) => $valor->delete());
            $atributo->delete();
        });
    }

    /**
     * @param  array{valor: string, slug: string|null, color_hex: string|null, orden: int}  $datos
     */
    public function guardarValor(Atributo $atributo, ?ValorAtributo $valor, array $datos): ValorAtributo
    {
        if ($atributo->tipo === TipoAtributo::Color && $datos['color_hex'] === null) {
            throw ValidationException::withMessages(['color_hex' => 'Los valores de un atributo de color requieren un color.']);
        }

        $valor ??= new ValorAtributo(['atributo_id' => $atributo->id]);

        $valor->fill([
            'valor' => $datos['valor'],
            'slug' => $datos['slug'] ?? ($valor->exists ? $valor->slug : $this->identificadores->slug('valores_atributo', $datos['valor'], longitudMaxima: 100, alcance: ['atributo_id' => $atributo->id])),
            'color_hex' => $datos['color_hex'] !== null ? strtoupper($datos['color_hex']) : null,
            'orden' => $datos['orden'],
        ])->save();

        return $valor;
    }

    public function eliminarValor(ValorAtributo $valor): void
    {
        if ($this->valoresEnUso([$valor->id])) {
            throw ValidationException::withMessages(['valor' => "El valor «{$valor->valor}» está en uso por variantes y no se puede eliminar."]);
        }

        $valor->delete();
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    private function valoresEnUso(array $ids): bool
    {
        return $ids !== [] && DB::table('valor_atributo_variante')->whereIn('valor_atributo_id', $ids)->exists();
    }
}
