<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarAtributos;
use App\Enums\TipoAtributo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\GuardarAtributoRequest;
use App\Http\Requests\Admin\Catalogo\GuardarValorAtributoRequest;
use App\Models\Atributo;
use App\Models\ValorAtributo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Atributos de variantes y sus valores.
 */
class AtributoController extends Controller
{
    public function __construct(private readonly GestionarAtributos $atributos) {}

    public function index(): Response
    {
        Gate::authorize('catalogo.atributos.gestionar');

        $usosValores = DB::table('valor_atributo_variante')
            ->selectRaw('valor_atributo_id, count(*) as total')
            ->groupBy('valor_atributo_id')
            ->pluck('total', 'valor_atributo_id');

        $productosPorAtributo = DB::table('atributo_producto')
            ->selectRaw('atributo_id, count(*) as total')
            ->groupBy('atributo_id')
            ->pluck('total', 'atributo_id');

        $atributos = Atributo::query()
            ->with(['valores' => fn ($consulta) => $consulta->orderBy('orden')->orderBy('id')])
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Atributo $atributo): array => [
                'id' => $atributo->id,
                'nombre' => $atributo->nombre,
                'slug' => $atributo->slug,
                'tipo' => $atributo->tipo->value,
                'tipo_etiqueta' => $atributo->tipo->etiqueta(),
                'orden' => $atributo->orden,
                'productos' => (int) $productosPorAtributo->get($atributo->id, 0),
                'valores' => $atributo->valores->map(fn (ValorAtributo $valor): array => [
                    'id' => $valor->id,
                    'valor' => $valor->valor,
                    'slug' => $valor->slug,
                    'color_hex' => $valor->color_hex,
                    'orden' => $valor->orden,
                    'variantes' => (int) $usosValores->get($valor->id, 0),
                ])->values(),
            ]);

        return Inertia::render('admin/catalogo/atributos/Index', [
            'atributos' => $atributos,
            'tipos' => TipoAtributo::opciones(),
        ]);
    }

    public function store(GuardarAtributoRequest $request): RedirectResponse
    {
        $atributo = $this->atributos->guardar(null, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Atributo «{$atributo->nombre}» creado."]);

        return back();
    }

    public function update(GuardarAtributoRequest $request, Atributo $atributo): RedirectResponse
    {
        $this->atributos->guardar($atributo, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Atributo actualizado.']);

        return back();
    }

    public function destroy(Atributo $atributo): RedirectResponse
    {
        Gate::authorize('catalogo.atributos.gestionar');

        $this->atributos->eliminar($atributo);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Atributo eliminado.']);

        return back();
    }

    public function guardarValor(GuardarValorAtributoRequest $request, Atributo $atributo): RedirectResponse
    {
        $this->atributos->guardarValor($atributo, null, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valor agregado.']);

        return back();
    }

    public function actualizarValor(GuardarValorAtributoRequest $request, Atributo $atributo, ValorAtributo $valor): RedirectResponse
    {
        abort_unless($valor->atributo_id === $atributo->id, 404);

        $this->atributos->guardarValor($atributo, $valor, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valor actualizado.']);

        return back();
    }

    public function eliminarValor(Atributo $atributo, ValorAtributo $valor): RedirectResponse
    {
        Gate::authorize('catalogo.atributos.gestionar');
        abort_unless($valor->atributo_id === $atributo->id, 404);

        $this->atributos->eliminarValor($valor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valor eliminado.']);

        return back();
    }
}
