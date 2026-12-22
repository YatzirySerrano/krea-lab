<?php

use App\Models\Departamento;
use App\Models\Empleado;
use App\Models\HorarioTrabajo;
use App\Models\Puesto;
use App\Models\Rol;
use App\Models\TipoIncidencia;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;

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
    $this->admin = usuarioPersonalCon(['personal.catalogos.gestionar']);
});

test('catalogs require the catalog permission', function () {
    $this->actingAs(usuarioPersonalCon(['personal.empleados.consultar']))
        ->post(route('admin.personal.catalogos.departamentos.store'), ['nombre' => 'Diseño'])
        ->assertForbidden();
});

test('a position name is unique within its department', function () {
    $diseno = Departamento::query()->create(['nombre' => 'Diseño']);
    $taller = Departamento::query()->create(['nombre' => 'Taller']);

    $this->actingAs($this->admin)->post(route('admin.personal.catalogos.puestos.store'), ['nombre' => 'Auxiliar', 'departamento_id' => $diseno->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.personal.catalogos.puestos.store'), ['nombre' => 'Auxiliar', 'departamento_id' => $taller->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.personal.catalogos.puestos.store'), ['nombre' => 'Auxiliar', 'departamento_id' => $diseno->id])->assertSessionHasErrors('nombre');

    expect(Puesto::query()->count())->toBe(2);
});

test('a work schedule validates days and stores them sorted', function () {
    $this->actingAs($this->admin)->post(route('admin.personal.catalogos.horarios.store'), [
        'nombre' => 'Matutino',
        'minutos_tolerancia' => 10,
        'dias' => [['dia' => 1, 'entrada' => '09:00', 'salida' => '08:00']],
    ])->assertSessionHasErrors('dias.0.salida');

    $this->actingAs($this->admin)->post(route('admin.personal.catalogos.horarios.store'), [
        'nombre' => 'Matutino',
        'minutos_tolerancia' => 10,
        'dias' => [['dia' => 2, 'entrada' => '09:00', 'salida' => '14:00'], ['dia' => 1, 'entrada' => '09:00', 'salida' => '14:00']],
    ])->assertSessionHasNoErrors();

    expect(array_column(HorarioTrabajo::query()->sole()->dias, 'dia'))->toBe([1, 2]);
});

test('a deactivated catalog entry stays on existing employees but cannot be newly assigned', function () {
    $rh = usuarioPersonalCon(['personal.empleados.crear', 'personal.empleados.editar']);
    $tipo = TipoIncidencia::query()->create(['nombre' => 'Retardo']);
    $diseno = Departamento::query()->create(['nombre' => 'Diseño']);
    $empleado = Empleado::factory()->create(['departamento_id' => $diseno->id]);

    $this->actingAs($this->admin)->put(route('admin.personal.catalogos.departamentos.update', $diseno), ['nombre' => 'Diseño', 'activo' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put(route('admin.personal.catalogos.tipos-incidencia.update', $tipo), ['nombre' => 'Retardo', 'activo' => false])->assertSessionHasNoErrors();

    $this->actingAs($rh)
        ->post(route('admin.personal.empleados.store'), ['nombres' => 'Eva', 'apellidos' => 'Luna', 'fecha_ingreso' => '2026-01-01', 'departamento_id' => $diseno->id])
        ->assertSessionHasErrors('departamento_id');

    $this->actingAs($rh)
        ->put(route('admin.personal.empleados.update', $empleado), ['nombres' => $empleado->nombres, 'apellidos' => $empleado->apellidos, 'fecha_ingreso' => '2026-01-15', 'departamento_id' => $diseno->id])
        ->assertSessionHasNoErrors();

    expect(Departamento::query()->count())->toBe(1);
});

test('incidents need an active incident type and cannot be managed through another employee URL', function () {
    $rh = usuarioPersonalCon(['personal.incidencias.gestionar']);
    $tipo = TipoIncidencia::query()->create(['nombre' => 'Retardo']);
    $empleado = Empleado::factory()->create();

    $this->actingAs($rh)
        ->post(route('admin.personal.empleados.incidencias.store', $empleado), ['tipo_incidencia_id' => $tipo->id, 'fecha' => '2026-12-01'])
        ->assertSessionHasNoErrors();

    $incidencia = $empleado->incidencias()->sole();

    $this->actingAs($rh)
        ->delete(route('admin.personal.empleados.incidencias.destroy', ['empleado' => Empleado::factory()->create(), 'incidencia' => $incidencia]))
        ->assertNotFound();
});

test('completing an activity stamps its completion time', function () {
    $rh = usuarioPersonalCon(['personal.actividades.gestionar']);
    $empleado = Empleado::factory()->create();

    $this->actingAs($rh)
        ->post(route('admin.personal.empleados.actividades.store', $empleado), ['titulo' => 'Inventario de vinil', 'estado' => 'pendiente', 'fecha' => '2026-12-01'])
        ->assertSessionHasNoErrors();
    $actividad = $empleado->actividades()->sole();
    expect($actividad->completada_en)->toBeNull();

    $this->actingAs($rh)
        ->put(route('admin.personal.empleados.actividades.update', ['empleado' => $empleado, 'actividad' => $actividad]), ['titulo' => 'Inventario de vinil', 'estado' => 'completada', 'fecha' => '2026-12-01'])
        ->assertSessionHasNoErrors();

    expect($actividad->fresh()->completada_en)->not->toBeNull();
});

test('the human resources role receives the personal permissions', function () {
    $rol = Rol::query()->where('name', 'recursos_humanos')->sole();

    expect($rol->hasPermissionTo('personal.empleados.consultar'))->toBeTrue()
        ->and($rol->hasPermissionTo('personal.compensaciones.gestionar'))->toBeTrue();
});
