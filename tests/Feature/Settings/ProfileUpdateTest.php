<?php

use App\Enums\MetodoPago;
use App\Models\Cliente;
use App\Models\DireccionCliente;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Models\Venta;
use App\Support\Permisos\CatalogoPermisos;
use Tests\Feature\Finanzas\MundoFinanciero;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Test@Example.com',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Taken@Example.com',
        ]);

    $response
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('profile.edit'));
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('a customer without history is deleted and the customer record is unlinked', function () {
    $user = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    $cliente = Cliente::factory()->create(['usuario_id' => $user->id]);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

    expect($user->fresh())->toBeNull()
        ->and($cliente->fresh()->usuario_id)->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('a customer with orders deletes the account: customer is anonymized and unlinked, history is kept', function () {
    $mundo = MundoFinanciero::crear();
    $usuario = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create(['email' => 'ana@example.com']);
    $mundo->cliente->forceFill(['usuario_id' => $usuario->id, 'correo' => 'ana@example.com', 'telefono' => '5512345678'])->save();
    DireccionCliente::query()->forceCreate([
        'cliente_id' => $mundo->cliente->id, 'destinatario' => 'Ana', 'calle' => 'Uno', 'numero_exterior' => '1',
        'colonia' => 'Centro', 'municipio' => 'Puebla', 'estado' => 'Puebla', 'codigo_postal' => '72000', 'pais' => 'MX',
    ]);
    $pedido = $mundo->pedido();
    $pedido->forceFill(['creado_por' => $usuario->id])->save();
    $mundo->cobrar($pedido, 116000, $mundo->caja, MetodoPago::Efectivo, 'cobro-cuenta');
    $venta = $mundo->entregar($pedido);

    $this->actingAs($usuario)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    $cliente = Cliente::query()->findOrFail($mundo->cliente->id);
    $cuenta = User::query()->findOrFail($usuario->id);

    expect($cliente->usuario_id)->toBeNull()
        ->and($cliente->correo)->toBeNull()
        ->and($cliente->telefono)->toBeNull()
        ->and($cliente->activo)->toBeFalse()
        ->and($cliente->nombre)->toBe("Cliente eliminado #{$cliente->id}")
        ->and(DireccionCliente::query()->where('cliente_id', $cliente->id)->count())->toBe(0)
        ->and(Venta::query()->whereKey($venta->id)->exists())->toBeTrue()
        ->and($cuenta->email)->not->toBe('ana@example.com')
        ->and($cuenta->activo)->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'eliminar_cuenta')->exists())->toBeTrue();

    $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'password']);
    $this->assertGuest();
});
