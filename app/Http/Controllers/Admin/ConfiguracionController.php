<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarConfiguracionRequest;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Support\Configuracion\DefinicionesConfiguracion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracionController extends Controller
{
    public function __construct(private readonly ServicioConfiguracion $configuracion) {}

    public function edit(Request $request, string $grupo): Response
    {
        abort_unless(DefinicionesConfiguracion::existe($grupo), 404);
        $definicion = DefinicionesConfiguracion::grupos()[$grupo];
        abort_unless($request->user()?->can($definicion['permiso_consultar']), 403);

        $valores = $this->configuracion->grupo($grupo);

        return Inertia::render('admin/configuracion/Grupo', [
            'grupo' => $grupo,
            'titulo' => $definicion['etiqueta'],
            'campos' => collect($definicion['campos'])
                ->map(fn (array $campo, string $clave): array => [
                    'clave' => $clave,
                    'etiqueta' => $campo['etiqueta'],
                    'ayuda' => $campo['ayuda'] ?? null,
                    'cifrado' => $campo['cifrado'] ?? false,
                    'multilinea' => in_array('max:500', $campo['reglas'], true) || in_array('max:300', $campo['reglas'], true),
                    'valor' => ($campo['cifrado'] ?? false) ? null : $valores[$clave],
                    'configurado' => $valores[$clave] !== null,
                ])
                ->values(),
            'puedeEditar' => $request->user()->can($definicion['permiso_editar']),
        ]);
    }

    public function update(GuardarConfiguracionRequest $request, string $grupo): RedirectResponse
    {
        /** @var array<string, scalar|null> $valores */
        $valores = $request->validated();
        $this->configuracion->guardar($grupo, $valores, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuración guardada.']);

        return to_route('admin.configuracion.edit', $grupo);
    }
}
