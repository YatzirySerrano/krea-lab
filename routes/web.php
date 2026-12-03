<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario->tieneAccesoErp()
            ? redirect()->route('admin.panel')
            : Inertia::render('Dashboard');
    })->name('dashboard');
});

require __DIR__.'/settings.php';
