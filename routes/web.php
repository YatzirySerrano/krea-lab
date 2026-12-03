<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Tienda pública. El contenido comercial (secciones, banners, catálogo) se administra desde el ERP (Fase 3).
*/
Route::inertia('/', 'tienda/Inicio')->name('home');

/*
| Destino posterior al inicio de sesión (Fortify `home`): personal al ERP, clientes a su portal.
*/
Route::middleware(['auth', 'verified'])->get('dashboard', function (Request $request) {
    /** @var User $usuario */
    $usuario = $request->user();

    return redirect()->route($usuario->tieneAccesoErp() ? 'admin.panel' : 'cuenta.inicio');
})->name('dashboard');

require __DIR__.'/cuenta.php';
require __DIR__.'/settings.php';
