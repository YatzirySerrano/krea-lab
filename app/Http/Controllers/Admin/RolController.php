<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Seguridad\GestionarRoles;
use App\Actions\Seguridad\PrevenirEscalacionPrivilegios;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarRolRequest;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RolController extends Controller
{
    public function __construct(
        private readonly GestionarRoles $roles,
        private readonly PrevenirEscalacionPrivilegios $escalacion,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Rol::class);

        $actor = $request->user();

        $roles = Rol::query()
            ->withCount(['users', 'permissions'])
            ->orderByDesc('es_sistema')
            ->orderBy('etiqueta')
            ->get()
            ->map(fn (Rol $rol): array => [
                'id' => $rol->id,
                'nombre' => $rol->name,
                'etiqueta' => $rol->etiquetaVisible(),
                'descripcion' => $rol->descripcion,
                'es_sistema' => $rol->es_sistema,
                'activo' => $rol->activo,
                'usuarios' => $rol->users_count,
                'permisos' => $rol->esSuperadministrador() ? count(CatalogoPermisos::nombres()) : $rol->permissions_count,
                'puedeEditar' => $actor?->can('update', $rol) ?? false,
                'puedeEliminar' => ($actor?->can('delete', $rol) ?? false) && $rol->users_count === 0,
            ]);

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'puedeCrear' => $actor?->can('create', Rol::class) ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Rol::class);

        return Inertia::render('admin/roles/Formulario', [
            'rol' => null,
            'catalogo' => $this->catalogo(),
            'soloLectura' => false,
            'permisosOtorgables' => $this->escalacion->permisosEfectivos($request->user()),
        ]);
    }

    public function store(GuardarRolRequest $request): RedirectResponse
    {
        /** @var array{etiqueta: string, descripcion?: string|null, permisos: list<string>} $datos */
        $datos = $request->validated();
        $rol = $this->roles->crear($datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Rol «{$rol->etiqueta}» creado."]);

        return to_route('admin.roles.edit', $rol);
    }

    /**
     * Muestra el rol para edición; los roles de sistema se presentan en solo lectura.
     */
    public function edit(Request $request, Rol $rol): Response
    {
        Gate::authorize('view', $rol);

        $rol->loadCount('users');

        return Inertia::render('admin/roles/Formulario', [
            'rol' => [
                'id' => $rol->id,
                'nombre' => $rol->name,
                'etiqueta' => $rol->etiquetaVisible(),
                'descripcion' => $rol->descripcion,
                'es_sistema' => $rol->es_sistema,
                'usuarios' => $rol->users_count,
                'permisos' => $rol->esSuperadministrador()
                    ? CatalogoPermisos::nombres()
                    : $rol->permissions()->pluck('name')->values()->all(),
            ],
            'catalogo' => $this->catalogo(),
            'soloLectura' => ! ($request->user()?->can('update', $rol) ?? false),
            'puedeDuplicar' => $request->user()?->can('create', Rol::class) ?? false,
            'permisosOtorgables' => $this->escalacion->permisosEfectivos($request->user()),
        ]);
    }

    public function update(GuardarRolRequest $request, Rol $rol): RedirectResponse
    {
        /** @var array{etiqueta: string, descripcion?: string|null, permisos: list<string>} $datos */
        $datos = $request->validated();
        $this->roles->actualizar($rol, $datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol actualizado.']);

        return to_route('admin.roles.edit', $rol);
    }

    public function duplicar(Request $request, Rol $rol): RedirectResponse
    {
        Gate::authorize('create', Rol::class);

        $copia = $this->roles->duplicar($rol, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$copia->etiqueta}»."]);

        return to_route('admin.roles.edit', $copia);
    }

    public function cambiarEstado(Request $request, Rol $rol): RedirectResponse
    {
        Gate::authorize('update', $rol);

        $datos = $request->validate([
            'activo' => ['required', 'boolean'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'motivo.required' => 'Indica el motivo del cambio.',
            'motivo.min' => 'Describe el motivo con al menos 5 caracteres.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $activo = (bool) $datos['activo'];
        $this->roles->cambiarEstado($rol, $activo, trim((string) $datos['motivo']), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => $activo
            ? "«{$rol->etiquetaVisible()}» vuelve a otorgar sus permisos."
            : "«{$rol->etiquetaVisible()}» quedó restringido: sus usuarios ya no reciben sus permisos."]);

        return back();
    }

    public function destroy(Rol $rol): RedirectResponse
    {
        Gate::authorize('delete', $rol);

        $this->roles->eliminar($rol);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol eliminado.']);

        return to_route('admin.roles.index');
    }

    /**
     * Catálogo de permisos agrupado por módulo para el formulario.
     *
     * @return list<array{modulo: string, etiqueta: string, permisos: list<array{nombre: string, descripcion: string, sensible: bool}>}>
     */
    private function catalogo(): array
    {
        $permisos = collect(CatalogoPermisos::permisos());

        return array_values(collect(CatalogoPermisos::modulos())
            ->map(fn (string $etiqueta, string $modulo): array => [
                'modulo' => $modulo,
                'etiqueta' => $etiqueta,
                'permisos' => array_values($permisos
                    ->filter(fn (array $definicion): bool => $definicion['modulo'] === $modulo)
                    ->map(fn (array $definicion, string $nombre): array => [
                        'nombre' => $nombre,
                        'descripcion' => $definicion['descripcion'],
                        'sensible' => $definicion['sensible'] ?? false,
                    ])
                    ->all()),
            ])
            ->filter(fn (array $grupo): bool => $grupo['permisos'] !== [])
            ->all());
    }
}
