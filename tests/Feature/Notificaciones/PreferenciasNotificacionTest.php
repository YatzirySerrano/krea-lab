<?php

use App\Models\Material;
use App\Models\PreferenciaNotificacion;
use App\Models\User;
use App\Notifications\AlertaExistenciaBaja;
use Illuminate\Notifications\Messages\MailMessage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->usuario = User::factory()->conRol('administrador')->create();
    $this->alerta = new AlertaExistenciaBaja(Material::factory()->create()->articulo, '2.0000');
});

test('low stock alerts use the notification center by default', function () {
    expect($this->alerta->via($this->usuario))->toBe(['database']);
});

test('a user can enable email and disable the notification center for low stock alerts', function () {
    $this->actingAs($this->usuario)
        ->get(route('admin.notificaciones.preferencias'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/notificaciones/Preferencias')
            ->where('tipos.0.tipo', 'inventario_bajo')
            ->where('tipos.0.canales.0', ['canal' => 'database', 'activo' => true])
            ->where('tipos.0.canales.1', ['canal' => 'mail', 'activo' => false]));

    $this->actingAs($this->usuario)
        ->put(route('admin.notificaciones.preferencias.guardar'), ['preferencias' => [
            ['tipo' => 'inventario_bajo', 'canal' => 'database', 'activo' => false],
            ['tipo' => 'inventario_bajo', 'canal' => 'mail', 'activo' => true],
        ]])
        ->assertSessionHasNoErrors();

    expect($this->alerta->via($this->usuario->fresh()))->toBe(['mail'])
        ->and($this->alerta->toMail($this->usuario))->toBeInstanceOf(MailMessage::class)
        ->and(PreferenciaNotificacion::query()->where('usuario_id', $this->usuario->id)->count())->toBe(2);
});

test('email is skipped while the address is unverified and unknown types or channels are rejected', function () {
    $sinVerificar = User::factory()->conRol('administrador')->unverified()->create();
    PreferenciaNotificacion::query()->create(['usuario_id' => $sinVerificar->id, 'tipo' => 'inventario_bajo', 'canal' => 'mail', 'activo' => true]);

    expect($this->alerta->via($sinVerificar))->toBe(['database']);

    $this->actingAs($this->usuario)
        ->put(route('admin.notificaciones.preferencias.guardar'), ['preferencias' => [
            ['tipo' => 'inventado', 'canal' => 'database', 'activo' => true],
            ['tipo' => 'inventario_bajo', 'canal' => 'sms', 'activo' => true],
        ]])
        ->assertSessionHasErrors(['preferencias.0.tipo', 'preferencias.1.canal']);
});

test('preferences only change the current user', function () {
    $otro = User::factory()->conRol('administrador')->create();

    $this->actingAs($this->usuario)->put(route('admin.notificaciones.preferencias.guardar'), ['preferencias' => [
        ['tipo' => 'inventario_bajo', 'canal' => 'database', 'activo' => false],
    ]]);

    expect($this->alerta->via($otro))->toBe(['database'])
        ->and($this->alerta->via($this->usuario->fresh()))->toBe([]);
});
