<?php

use App\Enums\ClaveTarifaCosteo;
use App\Enums\TipoComponenteReceta;
use App\Models\ArticuloInventario;
use App\Models\Maquina;
use App\Models\Material;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\Rol;
use App\Models\TarifaCosteo;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\VersionReceta;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;

/*
| Ayudantes compartidos por las pruebas de producción (no contiene pruebas).
*/

if (! function_exists('personalProduccionCon')) {
    /**
     * Usuario interno con exactamente los permisos indicados (además del acceso al ERP).
     *
     * @param  list<string>  $permisos
     */
    function personalProduccionCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

if (! function_exists('escenarioEjemploCosteo')) {
    /**
     * Ejemplo ilustrativo de PRODUCTION.md §5.2 (no son valores reales).
     *
     * @return array{version: VersionReceta, filamento: ArticuloInventario, maquina: Maquina}
     */
    function escenarioEjemploCosteo(bool $conTarifas = true): array
    {
        $gramo = UnidadMedida::query()->firstOrCreate(['clave' => 'g'], ['nombre' => 'Gramo', 'magnitud' => 'masa', 'factor_base' => '1']);
        $pieza = UnidadMedida::query()->firstOrCreate(['clave' => 'pza'], ['nombre' => 'Pieza', 'magnitud' => 'unidad', 'factor_base' => '1']);

        $filamento = Material::factory()->create()->articulo()->firstOrFail();
        $filamento->forceFill(['unidad_medida_id' => $gramo->id, 'costo_promedio' => '0.350000'])->save();

        $caja = Material::factory()->create()->articulo()->firstOrFail();
        $caja->forceFill(['unidad_medida_id' => $pieza->id, 'costo_promedio' => '800.000000'])->save();

        $maquina = Maquina::factory()->conDatosDeCosteo()->create();
        $receta = Receta::query()->create(['producto_id' => Producto::factory()->create()->id, 'nombre' => 'Pieza FDM']);
        $version = VersionReceta::query()->create(['receta_id' => $receta->id, 'numero' => 1]);

        $version->componentes()->create(['tipo' => TipoComponenteReceta::Material, 'articulo_inventario_id' => $filamento->id, 'cantidad' => '120', 'unidad_medida_id' => $gramo->id, 'merma_porcentaje' => '5']);
        $version->componentes()->create(['tipo' => TipoComponenteReceta::Empaque, 'articulo_inventario_id' => $caja->id, 'cantidad' => '1', 'unidad_medida_id' => $pieza->id, 'merma_porcentaje' => '0']);
        $version->operaciones()->create([
            'secuencia' => 1, 'nombre' => 'Impresión', 'tipo_maquina_id' => $maquina->tipo_maquina_id, 'maquina_id' => $maquina->id,
            'minutos_maquina' => '180', 'unidades_por_lote' => '1', 'minutos_preparacion' => '0', 'minutos_mano_obra' => '15',
        ]);

        if ($conTarifas) {
            foreach ([[ClaveTarifaCosteo::EnergiaKwh, '300'], [ClaveTarifaCosteo::ManoObraHora, '6000'], [ClaveTarifaCosteo::IndirectosPorcentaje, '10']] as [$clave, $valor]) {
                TarifaCosteo::query()->create(['clave' => $clave, 'valor' => $valor, 'vigente_desde' => now()->subDay()]);
            }
        }

        return ['version' => $version->fresh() ?? $version, 'filamento' => $filamento, 'maquina' => $maquina];
    }
}
