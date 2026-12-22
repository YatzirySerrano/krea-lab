<?php

use App\Http\Controllers\Admin\Personal\ActividadEmpleadoController;
use App\Http\Controllers\Admin\Personal\AsistenciaController;
use App\Http\Controllers\Admin\Personal\CatalogoPersonalController;
use App\Http\Controllers\Admin\Personal\CompensacionEmpleadoController;
use App\Http\Controllers\Admin\Personal\ContratoEmpleadoController;
use App\Http\Controllers\Admin\Personal\DocumentoEmpleadoController;
use App\Http\Controllers\Admin\Personal\EmpleadoController;
use App\Http\Controllers\Admin\Personal\IncidenciaEmpleadoController;
use App\Http\Controllers\Admin\Personal\SolicitudAusenciaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «personal» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy. Los recursos anidados verifican que pertenezcan al empleado
| de la URL (404 si no), para impedir acceso cruzado por identificador.
*/

Route::prefix('personal')->name('personal.')->group(function () {
    Route::resource('empleados', EmpleadoController::class)
        ->except(['destroy'])
        ->parameters(['empleados' => 'empleado']);
    Route::post('empleados/{empleado}/baja', [EmpleadoController::class, 'baja'])->name('empleados.baja');
    Route::post('empleados/{empleado}/reactivar', [EmpleadoController::class, 'reactivar'])->name('empleados.reactivar');

    Route::post('empleados/{empleado}/documentos', [DocumentoEmpleadoController::class, 'store'])->name('empleados.documentos.store');
    Route::get('empleados/{empleado}/documentos/{documento}/descargar', [DocumentoEmpleadoController::class, 'descargar'])->name('empleados.documentos.descargar');
    Route::delete('empleados/{empleado}/documentos/{documento}', [DocumentoEmpleadoController::class, 'destroy'])->name('empleados.documentos.destroy');

    Route::post('empleados/{empleado}/contratos', [ContratoEmpleadoController::class, 'store'])->name('empleados.contratos.store');
    Route::put('empleados/{empleado}/contratos/{contrato}', [ContratoEmpleadoController::class, 'update'])->name('empleados.contratos.update');
    Route::get('empleados/{empleado}/contratos/{contrato}/descargar', [ContratoEmpleadoController::class, 'descargar'])->name('empleados.contratos.descargar');

    Route::post('empleados/{empleado}/compensaciones', [CompensacionEmpleadoController::class, 'store'])->name('empleados.compensaciones.store');

    Route::post('empleados/{empleado}/incidencias', [IncidenciaEmpleadoController::class, 'store'])->name('empleados.incidencias.store');
    Route::delete('empleados/{empleado}/incidencias/{incidencia}', [IncidenciaEmpleadoController::class, 'destroy'])->name('empleados.incidencias.destroy');

    Route::post('empleados/{empleado}/actividades', [ActividadEmpleadoController::class, 'store'])->name('empleados.actividades.store');
    Route::put('empleados/{empleado}/actividades/{actividad}', [ActividadEmpleadoController::class, 'update'])->name('empleados.actividades.update');

    Route::get('asistencia', [AsistenciaController::class, 'index'])->name('asistencia.index');
    Route::post('asistencia', [AsistenciaController::class, 'store'])->name('asistencia.store');
    Route::patch('asistencia/{registro}/salida', [AsistenciaController::class, 'salida'])->name('asistencia.salida');
    Route::put('asistencia/{registro}', [AsistenciaController::class, 'update'])->name('asistencia.update');

    Route::get('ausencias', [SolicitudAusenciaController::class, 'index'])->name('ausencias.index');
    Route::post('ausencias', [SolicitudAusenciaController::class, 'store'])->name('ausencias.store');
    Route::post('ausencias/{solicitud}/aprobar', [SolicitudAusenciaController::class, 'aprobar'])->name('ausencias.aprobar');
    Route::post('ausencias/{solicitud}/rechazar', [SolicitudAusenciaController::class, 'rechazar'])->name('ausencias.rechazar');
    Route::post('ausencias/{solicitud}/cancelar', [SolicitudAusenciaController::class, 'cancelar'])->name('ausencias.cancelar');

    Route::get('catalogos', [CatalogoPersonalController::class, 'index'])->name('catalogos.index');
    Route::post('catalogos/departamentos', [CatalogoPersonalController::class, 'guardarDepartamento'])->name('catalogos.departamentos.store');
    Route::put('catalogos/departamentos/{departamento}', [CatalogoPersonalController::class, 'guardarDepartamento'])->name('catalogos.departamentos.update');
    Route::post('catalogos/puestos', [CatalogoPersonalController::class, 'guardarPuesto'])->name('catalogos.puestos.store');
    Route::put('catalogos/puestos/{puesto}', [CatalogoPersonalController::class, 'guardarPuesto'])->name('catalogos.puestos.update');
    Route::post('catalogos/horarios', [CatalogoPersonalController::class, 'guardarHorario'])->name('catalogos.horarios.store');
    Route::put('catalogos/horarios/{horario}', [CatalogoPersonalController::class, 'guardarHorario'])->name('catalogos.horarios.update');
    Route::post('catalogos/tipos-incidencia', [CatalogoPersonalController::class, 'guardarTipoIncidencia'])->name('catalogos.tipos-incidencia.store');
    Route::put('catalogos/tipos-incidencia/{tipo}', [CatalogoPersonalController::class, 'guardarTipoIncidencia'])->name('catalogos.tipos-incidencia.update');
});
