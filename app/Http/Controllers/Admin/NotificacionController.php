<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArticuloInventario;
use App\Models\Maquina;
use App\Models\PreferenciaNotificacion;
use App\Models\User;
use App\Support\Formato;
use App\Support\Notificaciones\TiposNotificacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Centro de notificaciones internas. Cada usuario solo consulta y modifica las suyas.
 */
class NotificacionController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $soloNoLeidas = $request->query('estado') === 'no_leidas';

        $notificaciones = $usuario->notifications()
            ->when($soloNoLeidas, fn ($consulta) => $consulta->whereNull('read_at'))
            ->reorder()
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (DatabaseNotification $notificacion): array => $this->presentar($notificacion, $usuario));

        return Inertia::render('admin/notificaciones/Index', [
            'notificaciones' => $notificaciones,
            'filtros' => ['estado' => $soloNoLeidas ? 'no_leidas' : ''],
            'totalNoLeidas' => $usuario->unreadNotifications()->count(),
        ]);
    }

    /**
     * Preferencias del propio usuario por tipo y canal.
     */
    public function preferencias(Request $request): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $elegidas = PreferenciaNotificacion::query()->where('usuario_id', $usuario->id)->get()
            ->mapWithKeys(fn (PreferenciaNotificacion $p): array => ["{$p->tipo}|{$p->canal}" => $p->activo]);

        $tipos = [];

        foreach (TiposNotificacion::todos() as $clave => $definicion) {
            $tipos[] = [
                'tipo' => $clave,
                'etiqueta' => $definicion['etiqueta'],
                'descripcion' => $definicion['descripcion'],
                'canales' => array_map(fn (string $canal): array => [
                    'canal' => $canal,
                    'activo' => (bool) ($elegidas["{$clave}|{$canal}"] ?? in_array($canal, $definicion['predeterminados'], true)),
                ], $definicion['canales']),
            ];
        }

        return Inertia::render('admin/notificaciones/Preferencias', [
            'tipos' => $tipos,
            'canales' => TiposNotificacion::etiquetasCanales(),
            'correoVerificado' => $usuario->email_verified_at !== null,
        ]);
    }

    public function guardarPreferencias(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $datos = $request->validate([
            'preferencias' => ['required', 'array', 'max:200'],
            'preferencias.*.tipo' => ['required', 'string', Rule::in(array_keys(TiposNotificacion::todos()))],
            'preferencias.*.canal' => ['required', 'string', Rule::in(array_keys(TiposNotificacion::etiquetasCanales()))],
            'preferencias.*.activo' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($datos, $usuario): void {
            foreach ($datos['preferencias'] as $preferencia) {
                $definicion = TiposNotificacion::todos()[$preferencia['tipo']];

                if (! in_array($preferencia['canal'], $definicion['canales'], true)) {
                    continue;
                }

                PreferenciaNotificacion::query()->updateOrCreate(
                    ['usuario_id' => $usuario->id, 'tipo' => $preferencia['tipo'], 'canal' => $preferencia['canal']],
                    ['activo' => (bool) $preferencia['activo']],
                );
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preferencias guardadas.']);

        return back();
    }

    public function marcarLeida(Request $request, string $notificacion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        /** @var DatabaseNotification $registro */
        $registro = $usuario->notifications()->whereKey($notificacion)->firstOrFail();
        $registro->markAsRead();

        return back();
    }

    public function marcarTodasLeidas(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $marcadas = $usuario->unreadNotifications()->update(['read_at' => now()]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $marcadas === 1 ? 'Se marcó 1 notificación como leída.' : "Se marcaron {$marcadas} notificaciones como leídas.",
        ]);

        return back();
    }

    /**
     * @return array{id: string, tipo: string|null, titulo: string, mensaje: string|null, leida: bool, fecha: string|null, enlace: array{href: string, etiqueta: string}|null}
     */
    private function presentar(DatabaseNotification $notificacion, User $usuario): array
    {
        /** @var array<string, mixed> $datos */
        $datos = $notificacion->data;
        $tipo = is_string($datos['tipo'] ?? null) ? $datos['tipo'] : null;

        return [
            'id' => (string) $notificacion->id,
            'tipo' => $tipo,
            'titulo' => is_string($datos['titulo'] ?? null) ? $datos['titulo'] : 'Notificación',
            'mensaje' => is_string($datos['mensaje'] ?? null) ? $datos['mensaje'] : null,
            'leida' => $notificacion->read_at !== null,
            'fecha' => Formato::fechaHora($notificacion->created_at),
            'enlace' => $this->enlace($tipo, $datos, $usuario),
        ];
    }

    /**
     * Enlace al recurso relacionado solo si la ruta existe y el usuario puede abrirla; nunca enlaces muertos.
     *
     * @param  array<string, mixed>  $datos
     * @return array{href: string, etiqueta: string}|null
     */
    private function enlace(?string $tipo, array $datos, User $usuario): ?array
    {
        if ($tipo === 'mantenimiento_preventivo') {
            return is_int($datos['maquina_id'] ?? null)
                && Route::has('admin.maquinaria.maquinas.show')
                && $usuario->can('maquinaria.maquinas.consultar')
                && Maquina::query()->whereKey($datos['maquina_id'])->exists()
                    ? ['href' => route('admin.maquinaria.maquinas.show', $datos['maquina_id'], false), 'etiqueta' => 'Ver máquina']
                    : null;
        }

        if ($tipo === 'exportacion_lista') {
            return Route::has('admin.reportes.exportaciones.index') && $usuario->can('reportes.exportar')
                ? ['href' => route('admin.reportes.exportaciones.index', [], false), 'etiqueta' => 'Ver exportaciones']
                : null;
        }

        if ($tipo !== 'inventario_bajo' || ! is_int($datos['articulo_inventario_id'] ?? null)) {
            return null;
        }

        if (Route::has('admin.inventario.materiales.show') && $usuario->can('inventario.materiales.consultar')) {
            $material = ArticuloInventario::query()->find($datos['articulo_inventario_id'])?->material;

            if ($material !== null) {
                return ['href' => route('admin.inventario.materiales.show', $material, false), 'etiqueta' => 'Ver material'];
            }
        }

        if (Route::has('admin.inventario.existencias.index') && $usuario->can('inventario.existencias.consultar')) {
            return ['href' => route('admin.inventario.existencias.index', [], false), 'etiqueta' => 'Ver existencias'];
        }

        return null;
    }
}
