<?php

use App\Actions\Catalogo\ValidarPersonalizacion;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->producto = Producto::factory()->create();
    $this->nombre = OpcionPersonalizacion::query()->create([
        'producto_id' => $this->producto->id, 'etiqueta' => 'Nombre', 'tipo' => 'texto',
        'es_obligatoria' => true, 'max_caracteres' => 10, 'costo_adicional_centavos' => 3000, 'dias_adicionales' => 1,
    ]);
    $this->hilo = OpcionPersonalizacion::query()->create([
        'producto_id' => $this->producto->id, 'etiqueta' => 'Hilo', 'tipo' => 'seleccion', 'dias_adicionales' => 2,
    ]);
    $this->dorado = $this->hilo->valores()->create(['valor' => 'Dorado', 'costo_adicional_centavos' => 1500]);
    $this->inactiva = OpcionPersonalizacion::query()->create([
        'producto_id' => $this->producto->id, 'etiqueta' => 'Retirada', 'tipo' => 'texto', 'activo' => false,
    ]);

    $this->validar = fn (array $respuestas): array => app(ValidarPersonalizacion::class)->ejecutar($this->producto->refresh(), $respuestas);
});

/**
 * @param  array<int|string, mixed>  $respuestas
 * @return array<string, mixed>
 */
function erroresPersonalizacion(Closure $validar, array $respuestas): array
{
    try {
        $validar($respuestas);
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

test('valid answers return the values with total surcharge and extra days', function () {
    $resultado = ($this->validar)([$this->nombre->id => '  Ana  ', $this->hilo->id => (string) $this->dorado->id]);

    expect($resultado['costo_adicional_centavos'])->toBe(4500)
        ->and($resultado['dias_adicionales'])->toBe(3)
        ->and($resultado['valores'])->toHaveCount(2)
        ->and($resultado['valores'][0]['valor'])->toBe('Ana')
        ->and($resultado['valores'][1]['valor'])->toBe('Dorado')
        ->and($resultado['valores'][1]['valor_opcion_id'])->toBe($this->dorado->id);
});

test('optional options left empty add nothing', function () {
    $resultado = ($this->validar)([$this->nombre->id => 'Ana', $this->hilo->id => '']);

    expect($resultado['costo_adicional_centavos'])->toBe(3000)->and($resultado['dias_adicionales'])->toBe(1)->and($resultado['valores'])->toHaveCount(1);
});

test('missing required options are rejected', function () {
    expect(erroresPersonalizacion($this->validar, []))->toHaveKey("personalizacion.{$this->nombre->id}");
});

test('unknown or inactive options are rejected', function () {
    $errores = erroresPersonalizacion($this->validar, [$this->nombre->id => 'Ana', 99999 => 'x', $this->inactiva->id => 'y']);

    expect($errores)->toHaveKeys(['personalizacion.99999', "personalizacion.{$this->inactiva->id}"]);
});

test('text over the character limit is rejected', function () {
    expect(erroresPersonalizacion($this->validar, [$this->nombre->id => 'Alejandrina Sofía']))->toHaveKey("personalizacion.{$this->nombre->id}");
});

test('values outside the option list are rejected', function () {
    $ajena = OpcionPersonalizacion::query()->create(['producto_id' => Producto::factory()->create()->id, 'etiqueta' => 'Otra', 'tipo' => 'seleccion']);
    $valorAjeno = $ajena->valores()->create(['valor' => 'Ajeno']);

    expect(erroresPersonalizacion($this->validar, [$this->nombre->id => 'Ana', $this->hilo->id => 'Dorado']))->toHaveKey("personalizacion.{$this->hilo->id}")
        ->and(erroresPersonalizacion($this->validar, [$this->nombre->id => 'Ana', $this->hilo->id => (string) $valorAjeno->id]))->toHaveKey("personalizacion.{$this->hilo->id}")
        ->and(erroresPersonalizacion($this->validar, [$this->nombre->id => ['Ana']]))->toHaveKey("personalizacion.{$this->nombre->id}");
});

test('free color and number options validate their format', function () {
    $color = OpcionPersonalizacion::query()->create(['producto_id' => $this->producto->id, 'etiqueta' => 'Color', 'tipo' => 'color']);
    $numero = OpcionPersonalizacion::query()->create(['producto_id' => $this->producto->id, 'etiqueta' => 'Número', 'tipo' => 'numero']);

    expect(erroresPersonalizacion($this->validar, [$this->nombre->id => 'Ana', $color->id => 'rojo', $numero->id => 'diez']))
        ->toHaveKeys(["personalizacion.{$color->id}", "personalizacion.{$numero->id}"]);

    $resultado = ($this->validar)([$this->nombre->id => 'Ana', $color->id => '#a1b2c3', $numero->id => '10']);

    expect(collect($resultado['valores'])->pluck('valor')->all())->toBe(['Ana', '#A1B2C3', '10']);
});
