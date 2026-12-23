<?php

use App\Enums\CategoriaDatoAuditoria;
use App\Models\Concerns\Auditable;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria\ClasificadorDatosAuditoria;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Columnas cuyo nombre indica un dato sensible. Toda columna así en un modelo Auditable debe estar declarada en
 * el clasificador o excluida de la auditoría.
 */
const PATRON_COLUMNA_SENSIBLE = '/costo|margen|utilidad|^sueldo|salario|llave|password|contrasena|^token|_token|secret|^curp$|^rfc$|^nss$|fecha_nacimiento|domicilio|contacto_emergencia|tarjeta|clabe|cvv/';

/**
 * @return list<class-string<Model>>
 */
function modelosAuditables(): array
{
    $modelos = [];

    foreach (glob(app_path('Models/*.php')) ?: [] as $archivo) {
        $clase = 'App\\Models\\'.basename($archivo, '.php');

        if (class_exists($clase) && in_array(Auditable::class, class_uses_recursive($clase), true)) {
            $modelos[] = $clase;
        }
    }

    return $modelos;
}

test('every sensitive column of an auditable model is classified or excluded from the audit log', function () {
    $clasificador = app(ClasificadorDatosAuditoria::class);
    $sinClasificar = [];
    $modelos = modelosAuditables();

    expect(count($modelos))->toBeGreaterThan(50);

    foreach ($modelos as $clase) {
        $modelo = new $clase;
        $modulo = (fn (): string => $this->moduloAuditoria)->call($modelo);
        $auditables = fn (array $atributos): array => $this->atributosAuditables($atributos);

        foreach (Schema::getColumnListing($modelo->getTable()) as $columna) {
            if (! preg_match(PATRON_COLUMNA_SENSIBLE, $columna)) {
                continue;
            }

            $seAudita = array_key_exists($columna, $auditables->call($modelo, [$columna => 'x']));

            if ($seAudita && $clasificador->declarada($modulo, $columna) === null) {
                $sinClasificar[] = "{$modelo->getTable()}.{$columna} (módulo {$modulo})";
            }
        }
    }

    expect($sinClasificar)->toBe([]);
});

test('secrets, personal data and salaries are never stored while costs are', function () {
    $registro = app(RegistradorAuditoria::class)->registrar(
        accion: 'editar',
        modulo: 'personal',
        valoresNuevos: [
            'curp' => 'XAXX010101HDFXXX09',
            'sueldo_base_centavos' => 2_500_000,
            'fecha_nacimiento' => null,
            'webhook_secret_cifrado' => 'abc',
            'costo_estimado_centavos' => 9500,
        ],
    );

    expect($registro->valores_nuevos)->toBe([
        'curp' => RegistradorAuditoria::VALOR_OCULTO,
        'sueldo_base_centavos' => RegistradorAuditoria::VALOR_OCULTO,
        'fecha_nacimiento' => null,
        'webhook_secret_cifrado' => RegistradorAuditoria::VALOR_OCULTO,
        'costo_estimado_centavos' => 9500,
    ]);
});

test('purchase prices in the audit log require the purchase price permission', function () {
    $clasificador = app(ClasificadorDatosAuditoria::class);
    $auditor = User::factory()->conRol('auditor')->create();
    $compras = User::factory()->conRol('auditor')->create();
    $compras->givePermissionTo('compras.precios.consultar');
    $valores = ['total_centavos' => 120_000, 'folio' => 'OC-1'];

    expect($clasificador->declarada('compras', 'total_centavos'))->toBe(CategoriaDatoAuditoria::PrecioCompra)
        ->and($clasificador->paraMostrar($valores, 'compras', $auditor))->toBe(['total_centavos' => ClasificadorDatosAuditoria::VALOR_RESTRINGIDO, 'folio' => 'OC-1'])
        ->and($clasificador->paraMostrar($valores, 'compras', $compras))->toBe($valores)
        ->and($clasificador->paraMostrar(['total_centavos' => 500], 'comercial', $auditor))->toBe(['total_centavos' => 500]);
});

test('shipping charges are public while undeclared cost-like keys stay restricted', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    $registro = app(RegistradorAuditoria::class)->registrar(
        'editar', 'tienda',
        valoresNuevos: ['costo_centavos' => 9900, 'detalle' => ['costo_interno_centavos' => 1200]],
    );

    $this->actingAs($auditor)->get(route('admin.auditoria.show', $registro))
        // MySQL reordena las claves JSON: se busca cada campo por nombre.
        ->assertInertia(fn ($page) => $page->where('registro.cambios', fn ($cambios) => collect($cambios)->firstWhere('campo', 'costo_centavos')['nuevo'] === 9900
            && collect($cambios)->firstWhere('campo', 'detalle')['nuevo']['costo_interno_centavos'] === ClasificadorDatosAuditoria::VALOR_RESTRINGIDO));

    expect(RegistroAuditoria::query()->find($registro->id)?->valores_nuevos['detalle']['costo_interno_centavos'])->toBe(1200);
});
