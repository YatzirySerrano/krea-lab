<?php

use App\Models\ArticuloInventario;
use App\Models\Maquina;
use App\Models\Material;
use App\Models\User;
use App\Notifications\AlertaExistenciaBaja;
use App\Notifications\ExportacionLista;
use App\Support\Notificaciones\TiposNotificacion;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function notificarInventarioBajo(User $usuario): string
{
    $articulo = ArticuloInventario::factory()->conMinimo('10')->create();
    $usuario->notify(new AlertaExistenciaBaja($articulo, '2.0000'));

    return (string) $usuario->notifications()->latest()->value('id');
}

test('users only see their own notifications, unread first', function () {
    $usuario = User::factory()->conRol('inventario')->create();
    $otro = User::factory()->conRol('inventario')->create();
    $leida = notificarInventarioBajo($usuario);
    $usuario->notifications()->whereKey($leida)->update(['read_at' => now()]);
    $this->travel(1)->minutes();
    $noLeida = notificarInventarioBajo($usuario);
    notificarInventarioBajo($otro);

    $this->actingAs($usuario)
        ->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/notificaciones/Index')
            ->where('notificaciones.total', 2)
            ->where('notificaciones.data.0.id', $noLeida)
            ->where('notificaciones.data.0.leida', false)
            ->where('notificaciones.data.0.titulo', 'Inventario bajo')
            ->where('notificaciones.data.1.id', $leida)
            ->where('totalNoLeidas', 1)
            ->where('notificacionesNoLeidas', 1));

    $this->actingAs($usuario)
        ->get(route('admin.notificaciones.index', ['estado' => 'no_leidas']))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('notificaciones.total', 1));
});

test('marking another user notification as read returns 404', function () {
    $usuario = User::factory()->conRol('inventario')->create();
    $otro = User::factory()->conRol('inventario')->create();
    $ajena = notificarInventarioBajo($otro);

    $this->actingAs($usuario)
        ->patch(route('admin.notificaciones.leer', $ajena))
        ->assertNotFound();
    $this->actingAs($usuario)
        ->patch(route('admin.notificaciones.leer', (string) Str::uuid()))
        ->assertNotFound();

    expect($otro->unreadNotifications()->count())->toBe(1);
});

test('a user can mark one of their notifications as read', function () {
    $usuario = User::factory()->conRol('inventario')->create();
    $propia = notificarInventarioBajo($usuario);

    $this->actingAs($usuario)
        ->patch(route('admin.notificaciones.leer', $propia))
        ->assertRedirect();

    expect($usuario->unreadNotifications()->count())->toBe(0);
});

test('mark all as read only affects the current user', function () {
    $usuario = User::factory()->conRol('inventario')->create();
    $otro = User::factory()->conRol('inventario')->create();
    notificarInventarioBajo($usuario);
    notificarInventarioBajo($usuario);
    notificarInventarioBajo($otro);

    $this->actingAs($usuario)
        ->patch(route('admin.notificaciones.leer-todas'))
        ->assertRedirect();

    expect($usuario->unreadNotifications()->count())->toBe(0)
        ->and($otro->unreadNotifications()->count())->toBe(1);
});

test('low stock notifications link to the material only when the user can open it', function () {
    $usuario = User::factory()->conRol('ventas')->create();
    $material = Material::factory()->create();
    $articulo = $material->articulo;
    $usuario->notify(new AlertaExistenciaBaja($articulo, '1.0000'));

    $this->actingAs($usuario)
        ->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('notificaciones.data.0.enlace', null));

    $usuario->givePermissionTo('inventario.materiales.consultar');

    $this->actingAs($usuario)
        ->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('notificaciones.data.0.enlace.href', route('admin.inventario.materiales.show', $material, false)));
});

test('non ERP users cannot open the notification center', function () {
    $cliente = User::factory()->create();

    $this->actingAs($cliente)->get(route('admin.notificaciones.index'))->assertForbidden();
});

test('preventive maintenance notifications link to the machine only for users who can open it', function () {
    $usuario = User::factory()->conRol('ventas')->create();
    $maquina = Maquina::factory()->create();
    $usuario->notifyNow(new class($maquina->id) extends Notification
    {
        public function __construct(private int $maquinaId) {}

        /** @return list<string> */
        public function via(object $notifiable): array
        {
            return ['database'];
        }

        /** @return array<string, mixed> */
        public function toArray(object $notifiable): array
        {
            return ['tipo' => 'mantenimiento_preventivo', 'titulo' => 'Mantenimiento preventivo', 'mensaje' => 'Próximo', 'maquina_id' => $this->maquinaId];
        }
    });

    $this->actingAs($usuario)->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('notificaciones.data.0.enlace', null));

    $usuario->givePermissionTo('maquinaria.maquinas.consultar');

    $this->actingAs($usuario)->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('notificaciones.data.0.enlace.href', route('admin.maquinaria.maquinas.show', $maquina, false)));
});

test('a ready export notification links to the exports page only for users who can export', function () {
    $conPermiso = User::factory()->conRol('administrador')->create();
    $conPermiso->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => ExportacionLista::class,
        'data' => ['tipo' => 'exportacion_lista', 'titulo' => 'Exportación lista', 'mensaje' => 'Lista.'],
    ]);

    $this->actingAs($conPermiso)->get(route('admin.notificaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('notificaciones.data.0.enlace.href', route('admin.reportes.exportaciones.index', [], false)));

    expect(TiposNotificacion::todos())->toHaveKey('exportacion_lista');
});
