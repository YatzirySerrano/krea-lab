<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\RegistrarTarifaCosteo;
use App\Enums\ClaveTarifaCosteo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\RegistrarTarifaCosteoRequest;
use App\Models\TarifaCosteo;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tarifas de costeo con historial de vigencias. Sin valores precargados; solo se agregan vigencias nuevas.
 */
class TarifaCosteoController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(Gate::any(['produccion.costos.consultar', 'produccion.tarifas.editar']), 403);

        $ahora = now();
        $tarifas = TarifaCosteo::query()->with('creador:id,name')->orderByDesc('vigente_desde')->orderByDesc('id')->get()->groupBy(fn (TarifaCosteo $t): string => $t->clave->value);

        $claves = array_map(function (ClaveTarifaCosteo $clave) use ($tarifas, $ahora): array {
            $historial = $tarifas->get($clave->value, collect());
            $vigente = $historial->first(fn (TarifaCosteo $t): bool => $t->vigente_desde->lessThanOrEqualTo($ahora) && ($t->vigente_hasta === null || $t->vigente_hasta->greaterThan($ahora)));
            $programada = $historial->first(fn (TarifaCosteo $t): bool => $t->vigente_desde->greaterThan($ahora));

            return [
                'clave' => $clave->value,
                'etiqueta' => $clave->etiqueta(),
                'unidad' => $clave->unidad(),
                'descripcion' => $clave->descripcion(),
                'es_porcentaje' => $clave->esPorcentaje(),
                'vigente' => $vigente !== null ? $this->presentar($vigente) : null,
                'programada' => $programada !== null ? $this->presentar($programada) : null,
                'historial' => $historial->map(fn (TarifaCosteo $t): array => $this->presentar($t))->values(),
            ];
        }, ClaveTarifaCosteo::cases());

        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/produccion/tarifas/Index', [
            'tarifas' => $claves,
            'puedeEditar' => $usuario->can('produccion.tarifas.editar'),
        ]);
    }

    public function store(RegistrarTarifaCosteoRequest $request, RegistrarTarifaCosteo $accion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $tarifa = $accion->ejecutar($request->clave(), $request->valorAlmacenado(), $request->vigenteDesde(), $request->notas(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tarifa «{$tarifa->clave->etiqueta()}» registrada con vigencia desde ".Formato::fechaHora($tarifa->vigente_desde).'.']);

        return to_route('admin.produccion.tarifas.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentar(TarifaCosteo $tarifa): array
    {
        return [
            'id' => $tarifa->id,
            'valor' => $tarifa->valor,
            'vigente_desde' => Formato::fechaHora($tarifa->vigente_desde),
            'vigente_hasta' => Formato::fechaHora($tarifa->vigente_hasta),
            'notas' => $tarifa->notas,
            'registrada_por' => $tarifa->creador?->name,
        ];
    }
}
