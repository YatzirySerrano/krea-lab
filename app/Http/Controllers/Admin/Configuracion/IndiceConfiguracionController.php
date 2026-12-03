<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Http\Controllers\Controller;
use App\Support\Configuracion\DefinicionesConfiguracion;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Concentrador de configuración: solo lista las secciones existentes que el usuario puede abrir.
 */
class IndiceConfiguracionController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();
        $grupos = DefinicionesConfiguracion::grupos();

        $secciones = [
            [
                'clave' => 'empresa',
                'titulo' => $grupos['empresa']['etiqueta'],
                'descripcion' => 'Nombre comercial, datos fiscales y de contacto que usa el sistema.',
                'href' => route('admin.configuracion.edit', 'empresa', false),
                'permiso' => $grupos['empresa']['permiso_consultar'],
            ],
            [
                'clave' => 'auditoria',
                'titulo' => $grupos['auditoria']['etiqueta'],
                'descripcion' => 'Política de conservación de la bitácora de auditoría.',
                'href' => route('admin.configuracion.edit', 'auditoria', false),
                'permiso' => $grupos['auditoria']['permiso_consultar'],
            ],
            [
                'clave' => 'unidades',
                'titulo' => 'Unidades de medida',
                'descripcion' => 'Unidades para materiales e inventario y su conversión a la unidad base.',
                'href' => route('admin.configuracion.unidades.index', [], false),
                'permiso' => 'configuracion.catalogos.gestionar',
            ],
            [
                'clave' => 'impuestos',
                'titulo' => 'Impuestos',
                'descripcion' => 'Impuestos trasladados y retenidos con su tasa.',
                'href' => route('admin.configuracion.impuestos.index', [], false),
                'permiso' => 'configuracion.catalogos.gestionar',
            ],
            [
                'clave' => 'categorias_materiales',
                'titulo' => 'Categorías de materiales',
                'descripcion' => 'Clasificación de materiales e insumos.',
                'href' => route('admin.configuracion.categorias.index', [], false),
                'permiso' => 'configuracion.catalogos.gestionar',
            ],
            [
                'clave' => 'folios',
                'titulo' => 'Series de folios',
                'descripcion' => 'Prefijo, longitud y siguiente número de cada documento.',
                'href' => route('admin.configuracion.folios.index', [], false),
                'permiso' => 'configuracion.folios.gestionar',
            ],
        ];

        $permitidas = array_values(array_map(
            fn (array $seccion): array => array_diff_key($seccion, ['permiso' => true]),
            array_filter($secciones, fn (array $seccion): bool => $usuario?->can($seccion['permiso']) ?? false),
        ));

        abort_if($permitidas === [], 403);

        return Inertia::render('admin/configuracion/Index', [
            'secciones' => $permitidas,
        ]);
    }
}
