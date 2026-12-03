<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Seguridad\GestionarUsuarios;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CambiarEstadoUsuarioRequest;
use App\Http\Requests\Admin\GuardarUsuarioRequest;
use App\Models\Rol;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    public function __construct(private readonly GestionarUsuarios $usuarios) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', 'string', 'max:125'],
            'estado' => ['nullable', 'in:activos,inactivos'],
        ]);

        $usuarios = User::query()
            ->with('roles:id,name,etiqueta')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(
                fn (Builder $q) => $q->where('name', 'like', "%{$buscar}%")->orWhere('email', 'like', "%{$buscar}%"),
            ))
            ->when($filtros['rol'] ?? null, fn (Builder $q, string $rol) => $q->role($rol))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('activo', $estado === 'activos'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $usuario): array => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'activo' => $usuario->activo,
                'correo_verificado' => $usuario->email_verified_at !== null,
                'dos_factores' => $usuario->tieneDosFactoresConfirmado(),
                'roles' => $usuario->roles->map(
                    fn (Model $rol): string => $rol instanceof Rol ? $rol->etiquetaVisible() : '',
                )->values(),
                'ultimo_acceso' => Formato::fechaHora($usuario->ultimo_acceso_en),
            ]);

        return Inertia::render('admin/usuarios/Index', [
            'usuarios' => $usuarios,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'rol' => $filtros['rol'] ?? '',
                'estado' => $filtros['estado'] ?? '',
            ],
            'roles' => $this->opcionesRoles($request->user()),
            'puedeCrear' => $request->user()?->can('create', User::class) ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/usuarios/Formulario', [
            'usuario' => null,
            'roles' => $this->opcionesRoles($request->user()),
            'puedeAsignarRoles' => true,
        ]);
    }

    public function store(GuardarUsuarioRequest $request): RedirectResponse
    {
        /** @var array{name: string, email: string, roles: list<string>} $datos */
        $datos = $request->validated();
        $usuario = $this->usuarios->crear($datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Usuario creado. Se envió a {$usuario->email} un enlace para establecer su contraseña."]);

        return to_route('admin.usuarios.index');
    }

    public function edit(Request $request, User $usuario): Response
    {
        Gate::authorize('update', $usuario);

        $actor = $request->user();

        return Inertia::render('admin/usuarios/Formulario', [
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'activo' => $usuario->activo,
                'dos_factores' => $usuario->tieneDosFactoresConfirmado(),
                'roles' => $usuario->getRoleNames()->values(),
                'ultimo_acceso' => Formato::fechaHora($usuario->ultimo_acceso_en),
                'creado' => Formato::fechaHora($usuario->created_at),
            ],
            'roles' => $this->opcionesRoles($actor),
            'puedeAsignarRoles' => $actor?->can('asignarRoles', $usuario) ?? false,
            'puedeCambiarEstado' => $actor?->can('cambiarEstado', $usuario) ?? false,
        ]);
    }

    public function update(GuardarUsuarioRequest $request, User $usuario): RedirectResponse
    {
        /** @var array{name: string, email: string, roles?: list<string>} $datos */
        $datos = $request->validated();

        if (! $request->user()?->can('asignarRoles', $usuario)) {
            unset($datos['roles']);
        }

        $this->usuarios->actualizar($usuario, $datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario actualizado.']);

        return to_route('admin.usuarios.edit', $usuario);
    }

    public function cambiarEstado(CambiarEstadoUsuarioRequest $request, User $usuario): RedirectResponse
    {
        $activo = $request->boolean('activo');
        $this->usuarios->cambiarEstado($usuario, $activo, $request->user(), $request->string('motivo')->toString() ?: null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $activo ? 'Usuario activado.' : 'Usuario desactivado y sesiones cerradas.']);

        return back();
    }

    /**
     * Roles que el usuario actual puede ver en los formularios. El superadministrador solo lo ve otro superadministrador.
     *
     * @return list<array{nombre: string, etiqueta: string, descripcion: string|null}>
     */
    private function opcionesRoles(?User $actor): array
    {
        return array_values(Rol::query()
            ->orderBy('etiqueta')
            ->get()
            ->reject(fn (Rol $rol): bool => $rol->esSuperadministrador() && ! $actor?->esSuperadministrador())
            ->map(fn (Rol $rol): array => [
                'nombre' => $rol->name,
                'etiqueta' => $rol->etiquetaVisible(),
                'descripcion' => $rol->descripcion,
            ])
            ->all());
    }
}
