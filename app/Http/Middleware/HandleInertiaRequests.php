<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn (): array => $this->datosAutorizacion($request->user()),
            'empresa' => fn (): array => $this->datosPublicosEmpresa(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Contador del centro de notificaciones; solo en el ERP y con sesión iniciada.
            'notificacionesNoLeidas' => fn (): ?int => $request->user() !== null && $request->routeIs('admin.*')
                ? $request->user()->unreadNotifications()->count()
                : null,
        ];
    }

    /**
     * Permisos efectivos para mostrar u ocultar navegación. El backend vuelve a autorizar cada acción.
     *
     * @return array{user: User|null, permisos: list<string>, roles: list<string>, accesoErp: bool}
     */
    private function datosAutorizacion(?User $usuario): array
    {
        if ($usuario === null) {
            return ['user' => null, 'permisos' => [], 'roles' => [], 'accesoErp' => false];
        }

        $permisos = $usuario->esSuperadministrador()
            ? CatalogoPermisos::nombres()
            : Listas::cadenas($usuario->getAllPermissions()->pluck('name'));

        return [
            'user' => $usuario,
            'permisos' => $usuario->activo ? $permisos : [],
            'roles' => Listas::cadenas($usuario->getRoleNames()),
            'accesoErp' => $usuario->tieneAccesoErp(),
        ];
    }

    /**
     * Datos de contacto públicos configurados en el ERP (nunca datos fiscales ni sensibles).
     *
     * @return array{nombre: string, telefono: string|null, correo: string|null, horario: string|null}
     */
    private function datosPublicosEmpresa(): array
    {
        $empresa = app(ServicioConfiguracion::class)->grupo('empresa');
        $nombre = config('app.name');

        return [
            'nombre' => $empresa['nombre_comercial'] ?? (is_string($nombre) ? $nombre : 'KREA LAB'),
            'telefono' => $empresa['telefono'],
            'correo' => $empresa['correo_contacto'],
            'horario' => $empresa['horario_atencion'],
        ];
    }
}
