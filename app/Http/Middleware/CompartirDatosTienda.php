<?php

namespace App\Http\Middleware;

use App\Models\Banner;
use App\Services\Configuracion\ServicioConfiguracion;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prop compartida `tienda` para las rutas públicas (sin tocar `HandleInertiaRequests`):
 * anuncios vigentes, contacto público y redes sociales oficiales configurados en el ERP.
 */
class CompartirDatosTienda
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('tienda', fn (): array => self::datos());

        return $next($request);
    }

    /**
     * @return array{anuncios: list<array{id: int, texto: string, enlace: array{texto: string, url: string}|null}>, contacto: array{whatsapp: string|null, direccion: string|null, mapa: string|null}, redes: list<array{red: string, url: string}>}
     */
    public static function datos(): array
    {
        $configuracion = app(ServicioConfiguracion::class);
        $contacto = $configuracion->grupo('contacto_publico');
        $redes = [];

        foreach ($configuracion->grupo('redes_sociales') as $red => $url) {
            if ($url !== null && $url !== '') {
                $redes[] = ['red' => $red, 'url' => $url];
            }
        }

        return [
            'anuncios' => array_values(Banner::query()->vigentes()->orderBy('orden')->orderByDesc('id')->limit(3)->get()
                ->map(fn (Banner $banner): array => [
                    'id' => $banner->id,
                    'texto' => $banner->texto,
                    'enlace' => $banner->enlace_url !== null && $banner->enlace_texto !== null
                        ? ['texto' => $banner->enlace_texto, 'url' => $banner->enlace_url]
                        : null,
                ])->all()),
            'contacto' => [
                'whatsapp' => $contacto['whatsapp'],
                'direccion' => $contacto['direccion_publica'],
                'mapa' => $contacto['enlace_mapa'],
            ],
            'redes' => $redes,
        ];
    }
}
