<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Support\Formato;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditoriaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RegistroAuditoria::class);

        /** @var array{buscar?: string|null, modulo?: string|null, accion?: string|null, usuario_id?: int|string|null, desde?: string|null, hasta?: string|null} $filtros */
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'modulo' => ['nullable', 'string', 'max:60'],
            'accion' => ['nullable', 'string', 'max:60'],
            'usuario_id' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $registros = RegistroAuditoria::query()
            ->filtrar($filtros, Formato::zonaHoraria())
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (RegistroAuditoria $registro): array => [
                'id' => $registro->id,
                'fecha' => Formato::fechaHora($registro->created_at),
                'usuario' => $registro->usuario_nombre,
                'accion' => $registro->accion,
                'modulo' => $registro->modulo,
                'entidad' => $registro->entidad_tipo ? class_basename($registro->entidad_tipo).' #'.$registro->entidad_id : null,
                'descripcion' => $registro->descripcion,
                'origen' => $registro->origen,
                'direccion_ip' => $registro->direccion_ip,
            ]);

        return Inertia::render('admin/auditoria/Index', [
            'registros' => $registros,
            'filtros' => array_merge(
                ['buscar' => '', 'modulo' => '', 'accion' => '', 'usuario_id' => '', 'desde' => '', 'hasta' => ''],
                array_filter($filtros, fn ($valor) => $valor !== null),
            ),
            'opciones' => [
                'modulos' => RegistroAuditoria::query()->distinct()->orderBy('modulo')->pluck('modulo'),
                'acciones' => RegistroAuditoria::query()->distinct()->orderBy('accion')->pluck('accion'),
                'usuarios' => User::query()
                    ->whereIn('id', RegistroAuditoria::query()->select('usuario_id')->whereNotNull('usuario_id')->distinct())
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (User $usuario): array => ['id' => $usuario->id, 'nombre' => $usuario->name]),
            ],
        ]);
    }

    public function show(Request $request, RegistroAuditoria $registro): Response
    {
        Gate::authorize('view', $registro);

        $verCostos = $this->puedeVerCostos($request->user(), $registro->modulo);
        $anteriores = $this->ocultarCostos($registro->valores_anteriores ?? [], $verCostos);
        $nuevos = $this->ocultarCostos($registro->valores_nuevos ?? [], $verCostos);
        $campos = array_values(array_unique([...array_keys($anteriores), ...array_keys($nuevos)]));

        return Inertia::render('admin/auditoria/Detalle', [
            'registro' => [
                'id' => $registro->id,
                'fecha' => Formato::fechaHora($registro->created_at),
                'usuario' => $registro->usuario_nombre,
                'usuario_id' => $registro->usuario_id,
                'accion' => $registro->accion,
                'modulo' => $registro->modulo,
                'entidad_tipo' => $registro->entidad_tipo ? class_basename($registro->entidad_tipo) : null,
                'entidad_id' => $registro->entidad_id,
                'descripcion' => $registro->descripcion,
                'motivo' => $registro->motivo,
                'direccion_ip' => $registro->direccion_ip,
                'agente_usuario' => $registro->agente_usuario,
                'id_correlacion' => $registro->id_correlacion,
                'origen' => $registro->origen,
                'contexto' => $registro->contexto === null ? null : $this->ocultarCostos($registro->contexto, $verCostos),
                'cambios' => array_map(fn (string $campo): array => [
                    'campo' => $campo,
                    'anterior' => $anteriores[$campo] ?? null,
                    'nuevo' => $nuevos[$campo] ?? null,
                ], $campos),
            ],
        ]);
    }

    /**
     * Los costos internos solo los ve quien tiene permiso de costos, aunque pueda consultar la auditoría. En los
     * registros de compras basta el permiso de precios de adquisición.
     */
    private function puedeVerCostos(?User $usuario, string $modulo): bool
    {
        if ($usuario === null) {
            return false;
        }

        return $usuario->can('catalogo.productos.consultar_costos')
            || $usuario->can('inventario.costos.consultar')
            || $usuario->can('produccion.costos.consultar')
            || ($modulo === 'compras' && $usuario->can(VisibilidadPreciosCompra::PERMISO));
    }

    /**
     * @param  array<string, mixed>  $valores
     * @return array<string, mixed>
     */
    private function ocultarCostos(array $valores, bool $verCostos): array
    {
        if ($verCostos) {
            return $valores;
        }

        foreach ($valores as $clave => $valor) {
            if (str_contains((string) $clave, 'costo')) {
                $valores[$clave] = '[Restringido: requiere permiso de costos]';
            } elseif (is_array($valor)) {
                $valores[$clave] = $this->ocultarCostos($valor, false);
            }
        }

        return $valores;
    }
}
