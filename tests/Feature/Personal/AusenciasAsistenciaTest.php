<?php

use App\Enums\EstadoSolicitudAusencia;
use App\Enums\OrigenAsistencia;
use App\Models\Empleado;
use App\Models\RegistroAsistencia;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\SolicitudAusencia;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
    $this->solicitante = usuarioPersonalCon(['personal.ausencias.consultar', 'personal.ausencias.solicitar']);
    $this->aprobador = usuarioPersonalCon(['personal.ausencias.consultar', 'personal.ausencias.aprobar']);
    $this->empleado = Empleado::factory()->create();
});

function solicitarAusencia(object $prueba, Empleado $empleado, string $inicio, string $fin): TestResponse
{
    return $prueba->actingAs($prueba->solicitante)->post(route('admin.personal.ausencias.store'), [
        'empleado_id' => $empleado->id,
        'tipo' => 'vacaciones',
        'fecha_inicio' => $inicio,
        'fecha_fin' => $fin,
    ]);
}

test('a request counts calendar days and starts as requested', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-04', '2027-01-08')->assertSessionHasNoErrors();

    $solicitud = SolicitudAusencia::query()->sole();

    expect($solicitud->dias)->toBe(5)
        ->and($solicitud->estado)->toBe(EstadoSolicitudAusencia::Solicitada)
        ->and($solicitud->solicitada_por)->toBe($this->solicitante->id);
});

test('overlapping pending or approved requests are rejected', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-04', '2027-01-08');

    solicitarAusencia($this, $this->empleado, '2027-01-08', '2027-01-10')->assertSessionHasErrors('fecha_inicio');

    SolicitudAusencia::query()->sole()->forceFill(['estado' => EstadoSolicitudAusencia::Rechazada])->saveQuietly();

    solicitarAusencia($this, $this->empleado, '2027-01-08', '2027-01-10')->assertSessionHasNoErrors();
});

test('an approver approves a request and the decision is audited', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-04', '2027-01-05');
    $solicitud = SolicitudAusencia::query()->sole();

    $this->actingAs($this->solicitante)->post(route('admin.personal.ausencias.aprobar', $solicitud))->assertForbidden();

    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.aprobar', $solicitud), ['comentario' => 'Autorizado'])->assertSessionHasNoErrors();

    $solicitud->refresh();
    expect($solicitud->estado)->toBe(EstadoSolicitudAusencia::Aprobada)
        ->and($solicitud->resuelta_por)->toBe($this->aprobador->id)
        ->and(RegistroAuditoria::query()->where('accion', 'aprobar')->where('entidad_id', (string) $solicitud->id)->exists())->toBeTrue();

    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.rechazar', $solicitud), ['comentario' => 'Tarde'])->assertForbidden();
});

test('rejection requires a comment', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-04', '2027-01-05');
    $solicitud = SolicitudAusencia::query()->sole();

    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.rechazar', $solicitud))->assertSessionHasErrors('comentario');
    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.rechazar', $solicitud), ['comentario' => 'Temporada alta'])->assertSessionHasNoErrors();

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudAusencia::Rechazada);
});

test('nobody approves their own request', function () {
    $propio = Empleado::factory()->create(['usuario_id' => $this->aprobador->id]);
    solicitarAusencia($this, $propio, '2027-02-01', '2027-02-02');

    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.aprobar', SolicitudAusencia::query()->sole()))->assertForbidden();
});

test('a pending request is cancelled by the requester but an approved one only by an approver', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-04', '2027-01-05');
    $pendiente = SolicitudAusencia::query()->sole();
    $this->actingAs($this->solicitante)->post(route('admin.personal.ausencias.cancelar', $pendiente))->assertSessionHasNoErrors();
    expect($pendiente->fresh()->estado)->toBe(EstadoSolicitudAusencia::Cancelada);

    solicitarAusencia($this, $this->empleado, '2027-03-01', '2027-03-02');
    $aprobada = SolicitudAusencia::query()->latest('id')->first();
    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.aprobar', $aprobada));

    $this->actingAs($this->solicitante)->post(route('admin.personal.ausencias.cancelar', $aprobada))->assertForbidden();
    $this->actingAs($this->aprobador)->post(route('admin.personal.ausencias.cancelar', $aprobada))->assertSessionHasNoErrors();
    expect($aprobada->fresh()->estado)->toBe(EstadoSolicitudAusencia::Cancelada);
});

test('the absence calendar lists the month requests', function () {
    solicitarAusencia($this, $this->empleado, '2027-01-30', '2027-02-02');

    $this->actingAs($this->aprobador)
        ->get(route('admin.personal.ausencias.index', ['mes' => '2027-02']))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/personal/ausencias/Index')
            ->has('calendario', 1)
            ->where('solicitudes.data.0.acciones.aprobar', true));

    $this->actingAs($this->aprobador)
        ->get(route('admin.personal.ausencias.index', ['mes' => '2027-03']))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('calendario', 0));
});

test('attendance is captured in commercial time and stored in UTC', function () {
    $this->travelTo('2026-12-10 20:00:00');
    $registrador = usuarioPersonalCon(['personal.asistencia.consultar', 'personal.asistencia.registrar']);

    $this->actingAs($registrador)
        ->post(route('admin.personal.asistencia.store'), ['empleado_id' => $this->empleado->id, 'entrada' => '2026-12-10T09:00'])
        ->assertSessionHasNoErrors();

    $registro = RegistroAsistencia::query()->sole();
    expect(DB::table('registros_asistencia')->value('entrada_en'))->toBe('2026-12-10 15:00:00')
        ->and($registro->fecha->toDateString())->toBe('2026-12-10')
        ->and($registro->origen)->toBe(OrigenAsistencia::Manual);

    $this->actingAs($registrador)
        ->post(route('admin.personal.asistencia.store'), ['empleado_id' => $this->empleado->id, 'entrada' => '2026-12-10T10:00'])
        ->assertSessionHasErrors('entrada');

    $this->actingAs($registrador)
        ->patch(route('admin.personal.asistencia.salida', $registro), ['salida' => '2026-12-10T08:00'])
        ->assertSessionHasErrors('salida');

    $this->actingAs($registrador)
        ->patch(route('admin.personal.asistencia.salida', $registro), ['salida' => '2026-12-10T13:30'])
        ->assertSessionHasNoErrors();

    expect($registro->fresh()->minutosTrabajados())->toBe(270);
});

test('attendance corrections require a reason and future times are rejected', function () {
    $this->travelTo('2026-12-10 20:00:00');
    $registrador = usuarioPersonalCon(['personal.asistencia.registrar']);

    $this->actingAs($registrador)
        ->post(route('admin.personal.asistencia.store'), ['empleado_id' => $this->empleado->id, 'entrada' => '2026-12-11T09:00'])
        ->assertSessionHasErrors('entrada');

    $this->actingAs($registrador)
        ->post(route('admin.personal.asistencia.store'), ['empleado_id' => $this->empleado->id, 'entrada' => '2026-12-10T09:00', 'salida' => '2026-12-10T12:00']);
    $registro = RegistroAsistencia::query()->sole();

    $this->actingAs($registrador)
        ->put(route('admin.personal.asistencia.update', $registro), ['entrada' => '2026-12-10T08:00', 'salida' => '2026-12-10T12:00'])
        ->assertSessionHasErrors('notas');

    $this->actingAs($registrador)
        ->put(route('admin.personal.asistencia.update', $registro), ['entrada' => '2026-12-10T08:00', 'salida' => '2026-12-10T12:00', 'notas' => 'Olvidó registrar'])
        ->assertSessionHasNoErrors();

    expect($registro->fresh()->origen)->toBe(OrigenAsistencia::Correccion);

    $soloConsulta = usuarioPersonalCon(['personal.asistencia.consultar']);
    $this->actingAs($soloConsulta)
        ->post(route('admin.personal.asistencia.store'), ['empleado_id' => $this->empleado->id, 'entrada' => '2026-12-10T13:00'])
        ->assertForbidden();
});
