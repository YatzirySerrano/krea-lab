<?php

require_once __DIR__.'/Ayudantes.php';

use App\Actions\Maquinaria\RegistrarUsoMaquina;
use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\EstadoMaquina;
use App\Enums\FuenteUsoMaquina;
use App\Models\AlertaMantenimiento;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;
use App\Models\PlanMantenimiento;
use App\Models\RegistroUsoMaquina;
use App\Notifications\AlertaMantenimientoPreventivo;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->operador = personalMaquinariaCon(['maquinaria.maquinas.consultar', 'maquinaria.maquinas.administrar', 'maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar']);
    $this->maquina = Maquina::factory()->create(['horometro_inicial_horas' => '10', 'horometro_horas' => '10']);
});

function registrarUso(object $prueba, string $inicio, string $fin): void
{
    $prueba->actingAs($prueba->operador)
        ->post(route('admin.maquinaria.usos.store', $prueba->maquina), ['inicio' => $inicio, 'fin' => $fin])
        ->assertSessionHasNoErrors();
}

test('usage updates the hour meter and voiding a record recalculates it', function () {
    registrarUso($this, now('America/Mexico_City')->subHours(5)->format('Y-m-d\TH:i'), now('America/Mexico_City')->subHours(2)->format('Y-m-d\TH:i'));
    registrarUso($this, now('America/Mexico_City')->subHours(2)->format('Y-m-d\TH:i'), now('America/Mexico_City')->subMinutes(30)->format('Y-m-d\TH:i'));

    expect($this->maquina->fresh()?->horometro_horas)->toBe('14.5000');

    $uso = RegistroUsoMaquina::query()->orderBy('id')->firstOrFail();
    $this->actingAs($this->operador)->post(route('admin.maquinaria.usos.anular', [$this->maquina, $uso]), ['motivo' => 'Captura duplicada'])->assertSessionHasNoErrors();

    expect($this->maquina->fresh()?->horometro_horas)->toBe('11.5000')
        ->and(fn () => $uso->fresh()?->update(['minutos' => '1']))->toThrow(LogicException::class)
        ->and(fn () => $uso->fresh()?->delete())->toThrow(LogicException::class);
});

test('a machine under maintenance does not accept production usage', function () {
    $this->maquina->forceFill(['estado' => EstadoMaquina::EnMantenimiento])->save();

    expect(fn () => app(RegistrarUsoMaquina::class)->ejecutar($this->maquina, now()->subHour(), now(), FuenteUsoMaquina::OrdenProduccion))
        ->toThrow(ValidationException::class);
});

test('hour based plans raise a single alert with advance notice and notify maintenance staff', function () {
    Notification::fake();
    $observador = personalMaquinariaCon(['maquinaria.mantenimientos.consultar']);
    $ajeno = personalMaquinariaCon(['maquinaria.maquinas.consultar']);

    $this->actingAs($this->operador)->post(route('admin.maquinaria.planes.store', $this->maquina), ['descripcion' => 'Lubricar ejes', 'cada_horas' => '10', 'aviso_anticipado_porcentaje' => '20'])->assertSessionHasNoErrors();

    registrarUso($this, now('America/Mexico_City')->subHours(9)->format('Y-m-d\TH:i'), now('America/Mexico_City')->subHours(2)->format('Y-m-d\TH:i'));
    expect(AlertaMantenimiento::query()->count())->toBe(0);

    registrarUso($this, now('America/Mexico_City')->subHours(2)->format('Y-m-d\TH:i'), now('America/Mexico_City')->subHour()->format('Y-m-d\TH:i'));
    registrarUso($this, now('America/Mexico_City')->subHour()->format('Y-m-d\TH:i'), now('America/Mexico_City')->subMinutes(10)->format('Y-m-d\TH:i'));
    $this->artisan('krea:revisar-mantenimientos')->assertSuccessful();

    expect(AlertaMantenimiento::query()->count())->toBe(1)
        ->and(AlertaMantenimiento::query()->sole()->estado)->toBe(EstadoAlertaMantenimiento::Abierta);

    Notification::assertSentTo([$observador, $this->operador], AlertaMantenimientoPreventivo::class);
    Notification::assertNotSentTo($ajeno, AlertaMantenimientoPreventivo::class);
    Notification::assertSentTimes(AlertaMantenimientoPreventivo::class, 2);
});

test('day based plans are checked by the scheduled command without duplicates', function () {
    PlanMantenimiento::query()->create(['maquina_id' => $this->maquina->id, 'descripcion' => 'Revisión mensual', 'cada_dias' => 30, 'aviso_anticipado_porcentaje' => '0', 'horometro_base_horas' => '10', 'fecha_base' => now()->subDays(29)->toDateString()]);

    $this->artisan('krea:revisar-mantenimientos')->assertSuccessful();
    expect(AlertaMantenimiento::query()->count())->toBe(0);

    $this->travel(1)->days();
    $this->artisan('krea:revisar-mantenimientos')->assertSuccessful();
    $this->artisan('krea:revisar-mantenimientos')->assertSuccessful();

    expect(AlertaMantenimiento::query()->count())->toBe(1)
        ->and(AlertaMantenimiento::query()->sole()->motivo->value)->toBe('dias');
});

test('completing the plan maintenance attends the alert and resets the plan base', function () {
    $plan = PlanMantenimiento::query()->create(['maquina_id' => $this->maquina->id, 'descripcion' => 'Cambio de banda', 'cada_dias' => 10, 'aviso_anticipado_porcentaje' => '0', 'horometro_base_horas' => '10', 'fecha_base' => now()->subDays(15)->toDateString()]);
    $this->artisan('krea:revisar-mantenimientos');
    $alerta = AlertaMantenimiento::query()->sole();

    $this->actingAs($this->operador)->post(route('admin.maquinaria.mantenimientos.store', $this->maquina), ['tipo' => 'preventivo', 'titulo' => 'Cambio de banda', 'alerta_id' => $alerta->id])->assertSessionHasNoErrors();
    $mantenimiento = MantenimientoMaquina::query()->sole();
    $this->actingAs($this->operador)->post(route('admin.maquinaria.mantenimientos.completar', $mantenimiento))->assertSessionHasNoErrors();

    expect($alerta->fresh()?->estado)->toBe(EstadoAlertaMantenimiento::Atendida)
        ->and($alerta->fresh()?->mantenimiento_maquina_id)->toBe($mantenimiento->id)
        ->and($plan->fresh()?->fecha_base->toDateString())->toBe(now()->toDateString())
        ->and(AlertaMantenimiento::query()->where('estado', 'abierta')->count())->toBe(0);
});

test('dismissing an alert requires a reason and frees the plan for a future alert', function () {
    PlanMantenimiento::query()->create(['maquina_id' => $this->maquina->id, 'descripcion' => 'Revisión', 'cada_dias' => 1, 'aviso_anticipado_porcentaje' => '0', 'horometro_base_horas' => '10', 'fecha_base' => now()->subDays(2)->toDateString()]);
    $this->artisan('krea:revisar-mantenimientos');
    $alerta = AlertaMantenimiento::query()->sole();

    $this->actingAs($this->operador)->post(route('admin.maquinaria.alertas.descartar', $alerta), [])->assertSessionHasErrors('motivo');
    $this->actingAs($this->operador)->post(route('admin.maquinaria.alertas.descartar', $alerta), ['motivo' => 'Se hizo fuera del sistema'])->assertSessionHasNoErrors();

    expect($alerta->fresh()?->estado)->toBe(EstadoAlertaMantenimiento::Descartada)
        ->and($alerta->fresh()?->plan_abierto_id)->toBeNull();
});
