<?php

use App\Enums\EstadoEmpleado;
use App\Models\Departamento;
use App\Models\Empleado;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\SolicitudAusencia;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('usuarioPersonalCon')) {
    /**
     * Usuario interno con exactamente los permisos indicados (además del acceso al ERP).
     *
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
    $this->rh = usuarioPersonalCon(['personal.empleados.consultar', 'personal.empleados.crear', 'personal.empleados.editar', 'personal.empleados.dar_baja', 'personal.datos_sensibles.consultar']);
    $this->consulta = usuarioPersonalCon(['personal.empleados.consultar']);
});

function datosEmpleado(array $extra = []): array
{
    return [
        'nombres' => 'Ana',
        'apellidos' => 'Gómez Ruiz',
        'fecha_ingreso' => '2026-03-01',
        ...$extra,
    ];
}

test('the employee number is generated from the folio series when left empty and is unique', function () {
    $this->actingAs($this->rh)->post(route('admin.personal.empleados.store'), datosEmpleado())->assertSessionHasNoErrors();
    $this->actingAs($this->rh)->post(route('admin.personal.empleados.store'), datosEmpleado(['nombres' => 'Luis']))->assertSessionHasNoErrors();

    expect(Empleado::query()->orderBy('id')->pluck('numero_empleado')->all())->toBe(['EMP-0001', 'EMP-0002']);

    $this->actingAs($this->rh)
        ->post(route('admin.personal.empleados.store'), datosEmpleado(['numero_empleado' => 'emp-0001']))
        ->assertSessionHasErrors('numero_empleado');
});

test('a generated number skips values already captured manually', function () {
    Empleado::factory()->create(['numero_empleado' => 'EMP-0001']);

    $this->actingAs($this->rh)->post(route('admin.personal.empleados.store'), datosEmpleado())->assertSessionHasNoErrors();

    expect(Empleado::query()->latest('id')->first()->numero_empleado)->toBe('EMP-0002');
});

test('sensitive personal data is encrypted at rest and hidden in the audit log', function () {
    $this->actingAs($this->rh)->post(route('admin.personal.empleados.store'), datosEmpleado([
        'curp' => 'gora850101mdfmzn09',
        'rfc' => 'GORA850101XY9',
        'nss' => '123-4567-8901',
        'domicilio' => 'Av. Siempre Viva 742',
    ]))->assertSessionHasNoErrors();

    $empleado = Empleado::query()->sole();
    $fila = DB::table('empleados')->where('id', $empleado->id)->first();

    expect($empleado->curp)->toBe('GORA850101MDFMZN09')
        ->and($empleado->nss)->toBe('12345678901')
        ->and($fila->curp)->not->toContain('GORA850101')
        ->and($fila->domicilio)->not->toContain('Siempre Viva');

    $registro = RegistroAuditoria::query()->where('entidad_tipo', $empleado->getMorphClass())->where('accion', 'crear')->sole();

    expect($registro->valores_nuevos['curp'])->toBe(RegistradorAuditoria::VALOR_OCULTO)
        ->and($registro->valores_nuevos['domicilio'])->toBe(RegistradorAuditoria::VALOR_OCULTO)
        ->and(json_encode($registro->valores_nuevos))->not->toContain('GORA850101')
        ->and($registro->valores_nuevos['nombres'])->toBe('Ana');
});

test('sensitive fields are ignored when the actor lacks the sensitive data permission', function () {
    $sinSensibles = usuarioPersonalCon(['personal.empleados.crear', 'personal.empleados.consultar']);

    $this->actingAs($sinSensibles)
        ->post(route('admin.personal.empleados.store'), datosEmpleado(['curp' => 'GORA850101MDFMZN09']))
        ->assertSessionHasNoErrors();

    expect(Empleado::query()->sole()->curp)->toBeNull();
});

test('the employee profile never sends sensitive data without permission and audits each consultation', function () {
    $empleado = Empleado::factory()->conDatosSensibles()->create();

    $this->actingAs($this->consulta)
        ->get(route('admin.personal.empleados.show', $empleado))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/personal/empleados/Detalle')
            ->where('datosSensibles', null)
            ->where('compensaciones', null)
            ->where('documentos', null)
            ->missing('empleado.curp'));

    $this->actingAs($this->rh)
        ->get(route('admin.personal.empleados.show', $empleado))
        ->assertInertia(fn (Assert $pagina) => $pagina->missing('datosSensibles'));

    expect(RegistroAuditoria::query()->where('accion', 'consultar_datos_sensibles')->count())->toBe(0);

    $this->actingAs($this->rh)
        ->get(route('admin.personal.empleados.show', $empleado))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->reloadOnly('datosSensibles', fn (Assert $recarga) => $recarga->where('datosSensibles.curp', 'GOMA850101HDFRRN09')));

    expect(RegistroAuditoria::query()->where('accion', 'consultar_datos_sensibles')->where('usuario_id', $this->rh->id)->count())->toBe(1);
});

test('read-only users cannot create, edit or terminate employees', function () {
    $empleado = Empleado::factory()->create();

    $this->actingAs($this->consulta)->post(route('admin.personal.empleados.store'), datosEmpleado())->assertForbidden();
    $this->actingAs($this->consulta)->put(route('admin.personal.empleados.update', $empleado), datosEmpleado())->assertForbidden();
    $this->actingAs($this->consulta)->post(route('admin.personal.empleados.baja', $empleado), ['fecha_baja' => '2026-12-01', 'motivo_baja' => 'Renuncia'])->assertForbidden();

    $sinPermisos = usuarioPersonalCon([]);
    $this->actingAs($sinPermisos)->get(route('admin.personal.empleados.index'))->assertForbidden();
});

test('the directory filters by department, status and search', function () {
    $diseno = Departamento::query()->create(['nombre' => 'Diseño']);
    Empleado::factory()->create(['nombres' => 'Carla', 'apellidos' => 'Ibarra Soto', 'departamento_id' => $diseno->id]);
    Empleado::factory()->create(['nombres' => 'Mario', 'apellidos' => 'Quintero Luna']);
    Empleado::factory()->deBaja()->create(['nombres' => 'Rosa', 'apellidos' => 'Ortega Paz', 'departamento_id' => $diseno->id]);

    $this->actingAs($this->consulta)
        ->get(route('admin.personal.empleados.index', ['departamento' => $diseno->id, 'estado' => 'activo']))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('empleados.data', 1)->where('empleados.data.0.nombre', fn (string $n) => str_starts_with($n, 'Carla')));

    $this->actingAs($this->consulta)
        ->get(route('admin.personal.empleados.index', ['buscar' => 'Quintero']))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('empleados.data', 1));
});

test('an employee cannot report to themselves or to a subordinate', function () {
    $jefe = Empleado::factory()->create();
    $subordinado = Empleado::factory()->create(['jefe_id' => $jefe->id]);

    $this->actingAs($this->rh)
        ->put(route('admin.personal.empleados.update', $jefe), datosEmpleado(['jefe_id' => $subordinado->id]))
        ->assertSessionHasErrors('jefe_id');

    $this->actingAs($this->rh)
        ->put(route('admin.personal.empleados.update', $jefe), datosEmpleado(['jefe_id' => $jefe->id]))
        ->assertSessionHasErrors('jefe_id');
});

test('a user account can be linked to only one employee', function () {
    $cuenta = User::factory()->create();
    Empleado::factory()->create(['usuario_id' => $cuenta->id]);

    $this->actingAs($this->rh)
        ->post(route('admin.personal.empleados.store'), datosEmpleado(['usuario_id' => $cuenta->id]))
        ->assertSessionHasErrors('usuario_id');
});

test('terminating an employee keeps the linked user account active unless deactivation is requested', function () {
    $cuenta = User::factory()->create();
    $empleado = Empleado::factory()->create(['usuario_id' => $cuenta->id]);

    $this->actingAs($this->rh)
        ->post(route('admin.personal.empleados.baja', $empleado), ['fecha_baja' => '2026-12-01', 'motivo_baja' => 'Renuncia voluntaria'])
        ->assertSessionHasNoErrors();

    $empleado->refresh();
    expect($empleado->estado)->toBe(EstadoEmpleado::Baja)
        ->and($empleado->fecha_baja->toDateString())->toBe('2026-12-01')
        ->and($cuenta->fresh()->activo)->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'dar_baja')->where('motivo', 'Renuncia voluntaria')->exists())->toBeTrue();
});

test('deactivating the linked account on termination requires the user management permission', function () {
    $cuenta = User::factory()->create();
    $empleado = Empleado::factory()->create(['usuario_id' => $cuenta->id]);

    $this->actingAs($this->rh)
        ->post(route('admin.personal.empleados.baja', $empleado), ['fecha_baja' => '2026-12-01', 'motivo_baja' => 'Término', 'desactivar_usuario' => true])
        ->assertSessionHasErrors('desactivar_usuario');

    expect($empleado->fresh()->estado)->toBe(EstadoEmpleado::Activo);

    $conUsuarios = usuarioPersonalCon(['personal.empleados.dar_baja', 'seguridad.usuarios.activar']);

    $this->actingAs($conUsuarios)
        ->post(route('admin.personal.empleados.baja', $empleado), ['fecha_baja' => '2026-12-01', 'motivo_baja' => 'Término', 'desactivar_usuario' => true])
        ->assertSessionHasNoErrors();

    expect($empleado->fresh()->estado)->toBe(EstadoEmpleado::Baja)
        ->and(User::query()->whereKey($cuenta->id)->exists())->toBeTrue()
        ->and($cuenta->fresh()->activo)->toBeFalse();
});

test('a terminated employee can be reactivated', function () {
    $empleado = Empleado::factory()->deBaja()->create();

    $this->actingAs($this->rh)->post(route('admin.personal.empleados.reactivar', $empleado))->assertSessionHasNoErrors();

    expect($empleado->fresh()->estado)->toBe(EstadoEmpleado::Activo)
        ->and($empleado->fresh()->fecha_baja)->toBeNull();
});

test('nobody links or unlinks their own account, so salary and absence self-checks cannot be bypassed', function () {
    $rh = usuarioPersonalCon(['personal.empleados.consultar', 'personal.empleados.editar', 'personal.compensaciones.gestionar', 'personal.ausencias.aprobar']);
    $propio = Empleado::factory()->create(['usuario_id' => $rh->id]);

    $this->actingAs($rh)
        ->put(route('admin.personal.empleados.update', $propio), datosEmpleado(['usuario_id' => null]))
        ->assertSessionHasErrors('usuario_id');
    expect($propio->fresh()->usuario_id)->toBe($rh->id);

    $sinCuenta = Empleado::factory()->create();
    $otro = usuarioPersonalCon(['personal.empleados.editar']);
    $this->actingAs($otro)
        ->put(route('admin.personal.empleados.update', $sinCuenta), datosEmpleado(['usuario_id' => $otro->id]))
        ->assertSessionHasErrors('usuario_id');

    // Aun si alguien con el permiso superior lo desliga, el historial lo sigue identificando como el titular.
    $admin = usuarioPersonalCon(['personal.empleados.editar', 'seguridad.usuarios.asignar_roles']);
    $this->actingAs($admin)
        ->put(route('admin.personal.empleados.update', $propio), datosEmpleado(['usuario_id' => null]))
        ->assertSessionHasNoErrors();
    expect($propio->fresh()->usuario_id)->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'vincular_usuario')->where('entidad_id', (string) $propio->id)->exists())->toBeTrue();

    $this->actingAs($rh)
        ->post(route('admin.personal.empleados.compensaciones.store', $propio->fresh()), ['sueldo_base' => '99999', 'periodicidad' => 'mensual', 'vigente_desde' => '2026-01-01'])
        ->assertForbidden();
    expect($rh->can('aprobar', SolicitudAusencia::query()->forceCreate([
        'empleado_id' => $propio->id, 'tipo' => 'vacaciones', 'fecha_inicio' => '2027-02-01', 'fecha_fin' => '2027-02-02', 'dias' => 2, 'estado' => 'solicitada',
    ])))->toBeFalse();
});

test('changing an existing link or linking an account with a previous record requires the superior permission', function () {
    $cuenta = User::factory()->create();
    $anterior = Empleado::factory()->create(['usuario_id' => $cuenta->id]);

    $this->actingAs($this->rh)
        ->put(route('admin.personal.empleados.update', $anterior), datosEmpleado(['usuario_id' => null]))
        ->assertSessionHasErrors('usuario_id');

    $admin = usuarioPersonalCon(['personal.empleados.editar', 'seguridad.usuarios.asignar_roles']);
    $this->actingAs($admin)->put(route('admin.personal.empleados.update', $anterior), datosEmpleado(['usuario_id' => null]))->assertSessionHasNoErrors();

    $nuevo = Empleado::factory()->create();
    $this->actingAs($this->rh)
        ->put(route('admin.personal.empleados.update', $nuevo), datosEmpleado(['usuario_id' => $cuenta->id]))
        ->assertSessionHasErrors('usuario_id');
    $this->actingAs($admin)
        ->put(route('admin.personal.empleados.update', $nuevo), datosEmpleado(['usuario_id' => $cuenta->id]))
        ->assertSessionHasNoErrors();

    $libre = User::factory()->create();
    $this->actingAs($this->rh)
        ->put(route('admin.personal.empleados.update', Empleado::factory()->create()), datosEmpleado(['usuario_id' => $libre->id]))
        ->assertSessionHasNoErrors();
});
