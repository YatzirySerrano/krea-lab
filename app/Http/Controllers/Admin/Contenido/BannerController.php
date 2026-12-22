<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarBannerRequest;
use App\Models\Banner;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Anuncios breves de la tienda con vigencia.
 */
class BannerController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('contenido.banners.gestionar');

        $local = fn (?Carbon $fecha): ?string => $fecha?->copy()->setTimezone(Formato::zonaHoraria())->format('Y-m-d\TH:i');
        $ahora = now();

        return Inertia::render('admin/contenido/banners/Index', [
            'banners' => Banner::query()->orderBy('orden')->orderByDesc('id')->get()
                ->map(fn (Banner $banner): array => [
                    'id' => $banner->id,
                    'texto' => $banner->texto,
                    'enlace_texto' => $banner->enlace_texto,
                    'enlace_url' => $banner->enlace_url,
                    'inicia_en' => $local($banner->inicia_en),
                    'termina_en' => $local($banner->termina_en),
                    'visible' => $banner->visible,
                    'orden' => $banner->orden,
                    'vigente' => $banner->visible
                        && ($banner->inicia_en === null || $banner->inicia_en->lte($ahora))
                        && ($banner->termina_en === null || $banner->termina_en->gt($ahora)),
                ])->values(),
        ]);
    }

    public function store(GuardarBannerRequest $request): RedirectResponse
    {
        Banner::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anuncio creado.']);

        return back();
    }

    public function update(GuardarBannerRequest $request, Banner $banner): RedirectResponse
    {
        $banner->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anuncio guardado.']);

        return back();
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        Gate::authorize('contenido.banners.gestionar');

        $banner->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anuncio eliminado.']);

        return back();
    }
}
