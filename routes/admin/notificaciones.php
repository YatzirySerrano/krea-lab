<?php

use App\Http\Controllers\Admin\NotificacionController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «notificaciones» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada usuario solo ve y modifica sus propias notificaciones.
*/

Route::get('notificaciones', [NotificacionController::class, 'index'])->name('notificaciones.index');
Route::get('notificaciones/preferencias', [NotificacionController::class, 'preferencias'])->name('notificaciones.preferencias');
Route::put('notificaciones/preferencias', [NotificacionController::class, 'guardarPreferencias'])->name('notificaciones.preferencias.guardar');
Route::patch('notificaciones/leidas', [NotificacionController::class, 'marcarTodasLeidas'])->name('notificaciones.leer-todas');
Route::patch('notificaciones/{notificacion}/leida', [NotificacionController::class, 'marcarLeida'])
    ->whereUuid('notificacion')
    ->name('notificaciones.leer');
