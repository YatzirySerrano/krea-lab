<?php

use App\Models\HistorialPrecioVariante;
use App\Models\VarianteProducto;

test('every price or estimated cost change is kept in the history', function () {
    $variante = VarianteProducto::factory()->create(['precio_centavos' => 25000]);

    $variante->update(['precio_centavos' => 27500]);
    $variante->update(['nombre' => 'Sin cambio de precio']);
    $variante->update(['costo_estimado_centavos' => 9000]);

    $historial = HistorialPrecioVariante::query()->where('variante_producto_id', $variante->id)->orderBy('id')->get();

    expect($historial)->toHaveCount(3)
        ->and($historial[1]->precio_anterior_centavos)->toBe(25000)
        ->and($historial[1]->precio_nuevo_centavos)->toBe(27500)
        ->and($historial[2]->costo_estimado_nuevo_centavos)->toBe(9000);
});
