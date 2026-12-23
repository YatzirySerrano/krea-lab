<?php

namespace App\Http\Middleware;

use App\Enums\TipoPagina;
use App\Models\Banner;
use App\Models\PaginaContenido;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Contenido\SerializadorContenido;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prop compartida `tienda` para las rutas públicas (sin tocar `HandleInertiaRequests`):
 * anuncios vigentes, contacto público, redes sociales oficiales y pie de página configurados en el ERP.
 *
 * @phpstan-type ColumnaPie array{titulo: string, enlaces: list<array{texto: string, url: string}>}
 * @phpstan-type Pie array{descripcion: string|null, columnas: list<ColumnaPie>, correo: string|null, telefono: string|null, horario: string|null, leyenda: string|null}
 */
class CompartirDatosTienda
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('tienda', fn (): array => self::datos());

        return $next($request);
    }

    /**
     * @return array{anuncios: list<array{id: int, texto: string, enlace: array{texto: string, url: string}|null}>, contacto: array{whatsapp: string|null, direccion: string|null, mapa: string|null}, redes: list<array{red: string, url: string}>, pie: Pie}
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
            'pie' => self::pie($configuracion),
        ];
    }

    /**
     * Pie administrable. Texto: grupo `pie_pagina`; contacto: grupo `empresa` (los mismos datos públicos que ya usa
     * el JSON-LD). Columnas: solo destinos que existen (catálogo, cuenta) y páginas publicadas; las legales, solo si
     * su versión publicada está aprobada. Una columna sin enlaces no se envía.
     *
     * @return Pie
     */
    public static function pie(ServicioConfiguracion $configuracion): array
    {
        $pie = $configuracion->grupo('pie_pagina');
        $empresa = $configuracion->grupo('empresa');
        $serializador = app(SerializadorContenido::class);

        $paginas = PaginaContenido::query()->publicadas()->where('tipo', '!=', TipoPagina::Inicio->value)->orderBy('id')->get();
        $enlacesDe = fn (TipoPagina $tipo): array => array_values($paginas
            ->filter(fn (PaginaContenido $pagina): bool => $pagina->tipo === $tipo && ! $pagina->pendienteAprobacion())
            ->map(fn (PaginaContenido $pagina): array => ['texto' => $pagina->titulo, 'url' => $serializador->urlPublica($pagina)])
            ->all());

        $columnas = [
            ['titulo' => 'Tienda', 'enlaces' => [
                ['texto' => 'Catálogo', 'url' => route('tienda.catalogo')],
                ['texto' => 'Colecciones', 'url' => route('tienda.colecciones.index')],
            ]],
            ['titulo' => 'Servicios', 'enlaces' => $enlacesDe(TipoPagina::Servicio)],
            ['titulo' => 'KREA LAB', 'enlaces' => $enlacesDe(TipoPagina::Institucional)],
            ['titulo' => 'Legal', 'enlaces' => $enlacesDe(TipoPagina::Legal)],
            ['titulo' => 'Mi cuenta', 'enlaces' => [
                ['texto' => 'Mi cuenta', 'url' => route('cuenta.inicio')],
                ['texto' => 'Mis pedidos', 'url' => route('cuenta.pedidos.index')],
                ['texto' => 'Mis cotizaciones', 'url' => route('cuenta.cotizaciones.index')],
            ]],
        ];

        return [
            'descripcion' => $pie['descripcion'],
            'columnas' => array_values(array_filter($columnas, fn (array $columna): bool => $columna['enlaces'] !== [])),
            'correo' => $empresa['correo_contacto'],
            'telefono' => $empresa['telefono'],
            'horario' => $empresa['horario_atencion'],
            'leyenda' => $pie['leyenda'],
        ];
    }
}
