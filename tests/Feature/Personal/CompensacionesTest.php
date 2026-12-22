<?php

use App\Models\CompensacionEmpleado;
use App\Models\Empleado;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('usuarioPersonalCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function usuarioPersonalCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->nomina = usuarioPersonalCon(['personal.empleados.consultar', 'personal.compensaciones.consultar', 'personal.compensaciones.gestionar']);
    $this->empleado = Empleado::factory()->create();
});

test('salary is captured in pesos, stored in centavos and closes the previous validity', function () {
    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '15000.50', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '16500', 'periodicidad' => 'quincenal', 'vigente_desde' => '2026-07-01'])
        ->assertSessionHasNoErrors();

    $historial = CompensacionEmpleado::query()->orderBy('vigente_desde')->get();

    expect($historial)->toHaveCount(2)
        ->and($historial[0]->sueldo_base_centavos)->toBe(1500050)
        ->and($historial[0]->vigente_hasta->toDateString())->toBe('2026-06-30')
        ->and($historial[1]->sueldo_base_centavos)->toBe(1650000)
        ->and($historial[1]->vigente_hasta)->toBeNull();
});

test('a new salary cannot start on or before the current one', function () {
    $this->actingAs($this->nomina)->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '15000', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-05-01']);

    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '17000', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-05-01'])
        ->assertSessionHasErrors('vigente_desde');

    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '15000.123', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-08-01'])
        ->assertSessionHasErrors('sueldo_base');
});

test('salary amounts never reach the audit log', function () {
    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '15432.10', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01']);

    $registros = RegistroAuditoria::query()->where('modulo', 'personal')->get();

    expect($registros->pluck('accion')->all())->toContain('cambiar_sueldo')
        ->and($registros->toJson())->not->toContain('1543210')
        ->and($registros->toJson())->not->toContain('15432');
});

test('salary data is not sent to users without the compensation permission', function () {
    CompensacionEmpleado::query()->create(['empleado_id' => $this->empleado->id, 'sueldo_base_centavos' => 2000000, 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01']);
    $consulta = usuarioPersonalCon(['personal.empleados.consultar']);

    $this->actingAs($consulta)
        ->get(route('admin.personal.empleados.show', $this->empleado))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('compensaciones', null))
        ->assertDontSee('2000000');

    $this->actingAs($this->nomina)
        ->get(route('admin.personal.empleados.show', $this->empleado))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('compensaciones.0.sueldo_base_centavos', 2000000));

    $this->actingAs($consulta)
        ->post(route('admin.personal.empleados.compensaciones.store', $this->empleado), ['sueldo_base' => '1', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-08-01'])
        ->assertForbidden();
});

test('nobody can register their own salary change', function () {
    $empleadoPropio = Empleado::factory()->create(['usuario_id' => $this->nomina->id]);

    $this->actingAs($this->nomina)
        ->post(route('admin.personal.empleados.compensaciones.store', $empleadoPropio), ['sueldo_base' => '99999', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01'])
        ->assertForbidden();
});

test('terminating an employee closes the current salary validity', function () {
    $rh = usuarioPersonalCon(['personal.empleados.dar_baja']);
    CompensacionEmpleado::query()->create(['empleado_id' => $this->empleado->id, 'sueldo_base_centavos' => 1000000, 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01']);

    $this->actingAs($rh)->post(route('admin.personal.empleados.baja', $this->empleado), ['fecha_baja' => '2026-11-30', 'motivo_baja' => 'Renuncia']);

    expect(CompensacionEmpleado::query()->sole()->vigente_hasta->toDateString())->toBe('2026-11-30');
});
