<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Seguridad\GestionarUsuarios;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AsignarRolesUsuarioRequest;
use App\Http\Requests\Admin\CambiarEstadoUsuarioRequest;
use App\Http\Requests\Admin\GuardarUsuarioRequest;
use App\Models\Rol;
use App\Models\User;
use App\Support\Formato;
use App\Support\Listas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Usuarios del sistema. Datos, roles, estado y sesiones son operaciones independientes con permisos propios.
 */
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

        return Inertia::render('admin/usuarios/Crear', [
            'roles' => $this->opcionesRoles($request->user()),
            'puedeAsignarRoles' => $request->user()?->can('seguridad.usuarios.asignar_roles') ?? false,
        ]);
    }

    public function store(GuardarUsuarioRequest $request): RedirectResponse
    {
        /** @var array{name: string, email: string, roles?: list<string>} $datos */
        $datos = $request->validated();
        $usuario = $this->usuarios->crear($datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Usuario creado. Se envió a {$usuario->email} un enlace para establecer su contraseña."]);

        return to_route('admin.usuarios.show', $usuario);
    }

    /**
     * Detalle del usuario. Cada sección se habilita según el permiso de su acción.
     */
    public function show(Request $request, User $usuario): Response
    {
        Gate::authorize('view', $usuario);

        $actor = $request->user();
        $puedeCerrarSesiones = $actor?->can('cerrarSesiones', $usuario) ?? false;

        return Inertia::render('admin/usuarios/Detalle', [
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'activo' => $usuario->activo,
                'correo_verificado' => $usuario->email_verified_at !== null,
                'dos_factores' => $usuario->tieneDosFactoresConfirmado(),
                'roles' => Listas::cadenas($usuario->getRoleNames()),
                'ultimo_acceso' => Formato::fechaHora($usuario->ultimo_acceso_en),
                'creado' => Formato::fechaHora($usuario->created_at),
                'es_actual' => $actor?->is($usuario) ?? false,
            ],
            'roles' => $this->opcionesRoles($actor),
            'sesiones' => $puedeCerrarSesiones ? $this->sesionesDe($usuario, $request) : [],
            'permisos' => [
                'editar' => $actor?->can('update', $usuario) ?? false,
                'asignarRoles' => ($actor?->can('asignarRoles', $usuario) ?? false)
                    && ($actor->esSuperadministrador() || ! $actor->is($usuario)),
                'cambiarEstado' => $actor?->can('cambiarEstado', $usuario) ?? false,
                'cerrarSesiones' => $puedeCerrarSesiones,
            ],
        ]);
    }

    public function update(GuardarUsuarioRequest $request, User $usuario): RedirectResponse
    {
        /** @var array{name: string, email: string} $datos */
        $datos = $request->safe()->only(['name', 'email']);
        /** @var User $actor */
        $actor = $request->user();
        $this->usuarios->actualizarDatos($usuario, $datos, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos del usuario actualizados.']);

        return to_route('admin.usuarios.show', $usuario);
    }

    public function actualizarRoles(AsignarRolesUsuarioRequest $request, User $usuario): RedirectResponse
    {
        $this->usuarios->sincronizarRoles($usuario, Listas::cadenas($request->array('roles')), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Roles actualizados.']);

        return to_route('admin.usuarios.show', $usuario);
    }

    public function cambiarEstado(CambiarEstadoUsuarioRequest $request, User $usuario): RedirectResponse
    {
        $activo = $request->boolean('activo');
        $this->usuarios->cambiarEstado($usuario, $activo, $request->user(), $request->string('motivo')->toString() ?: null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $activo ? 'Usuario activado.' : 'Usuario desactivado y sesiones cerradas.']);

        return back();
    }

    public function cerrarSesiones(Request $request, User $usuario): RedirectResponse
    {
        Gate::authorize('cerrarSesiones', $usuario);

        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);
        $cerradas = $this->usuarios->cerrarSesiones($usuario, $datos['motivo'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se cerraron {$cerradas} sesiones."]);

        return back();
    }

    /**
     * @return list<array{dispositivo: string, direccion_ip: string|null, ultima_actividad: string|null, actual: bool}>
     */
    private function sesionesDe(User $usuario, Request $request): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        $idActual = $request->hasSession() ? $request->session()->getId() : null;

        return array_values(DB::table(config('session.table', 'sessions'))
            ->where('user_id', $usuario->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $sesion): array => [
                'dispositivo' => Str::limit(is_string($sesion->user_agent ?? null) ? $sesion->user_agent : 'Desconocido', 120),
                'direccion_ip' => is_string($sesion->ip_address ?? null) ? $sesion->ip_address : null,
                'ultima_actividad' => is_numeric($sesion->last_activity ?? null)
                    ? Formato::fechaHora(CarbonImmutable::createFromTimestamp((int) $sesion->last_activity))
                    : null,
                'actual' => ($sesion->id ?? null) === $idActual,
            ])
            ->all());
    }

    /**
     * Roles visibles en formularios. El superadministrador solo lo ve otro superadministrador.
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
