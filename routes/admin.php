<?php

use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\ConfiguracionController;
use App\Http\Controllers\Admin\PanelController;
use App\Http\Controllers\Admin\RolController;
use App\Http\Controllers\Admin\UsuarioController;
use Illuminate\Support\Facades\Route;

/*
| ERP administrativo. Toda ruta exige sesión, correo verificado, permiso `erp.acceder` y 2FA.
| Cada acción vuelve a autorizarse con su policy o permiso específico.
*/

Route::middleware(['auth', 'verified', 'erp'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', PanelController::class)->name('panel');

        Route::resource('usuarios', UsuarioController::class)
            ->except(['edit', 'destroy'])
            ->parameters(['usuarios' => 'usuario']);
        Route::put('usuarios/{usuario}/roles', [UsuarioController::class, 'actualizarRoles'])
            ->name('usuarios.roles');
        Route::patch('usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
            ->name('usuarios.estado');
        Route::delete('usuarios/{usuario}/sesiones', [UsuarioController::class, 'cerrarSesiones'])
            ->name('usuarios.sesiones');

        Route::resource('roles', RolController::class)
            ->except(['show'])
            ->parameters(['roles' => 'rol']);
        Route::patch('roles/{rol}/estado', [RolController::class, 'cambiarEstado'])->name('roles.estado');
        Route::post('roles/{rol}/duplicar', [RolController::class, 'duplicar'])->name('roles.duplicar');

        Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::get('auditoria/{registro}', [AuditoriaController::class, 'show'])->name('auditoria.show');

        // Un archivo por módulo (cada módulo es dueño del suyo).
        foreach ([
            'configuracion', 'catalogo', 'inventario', 'compras', 'notificaciones',
            'comercial', 'finanzas', 'produccion', 'maquinaria', 'personal', 'contenido', 'reportes',
            'punto-venta', 'posventa', 'tienda',
        ] as $modulo) {
            require __DIR__."/admin/{$modulo}.php";
        }

        // Grupos de configuración escalar; va al final para no capturar rutas más específicas de /configuracion.
        Route::get('configuracion/{grupo}', [ConfiguracionController::class, 'edit'])->name('configuracion.edit');
        Route::put('configuracion/{grupo}', [ConfiguracionController::class, 'update'])->name('configuracion.update');
    });
