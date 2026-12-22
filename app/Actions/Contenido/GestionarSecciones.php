<?php

namespace App\Actions\Contenido;

use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición, orden y visibilidad de las secciones (borrador) de una página.
 * Los cambios no llegan al público hasta publicar la página.
 */
class GestionarSecciones
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * @param  array{variante: string, ancla: string|null, superficie: string, efectos: array<array-key, mixed>, datos: array<string, mixed>, visible: bool}  $valores
     */
    public function crear(PaginaContenido $pagina, TipoSeccion $tipo, array $valores): SeccionContenido
    {
        return DB::transaction(function () use ($pagina, $tipo, $valores): SeccionContenido {
            $orden = (int) $pagina->secciones()->max('orden') + 1;

            $seccion = new SeccionContenido(['pagina_contenido_id' => $pagina->id, 'tipo' => $tipo, 'orden' => $orden]);
            $this->asignar($seccion, $tipo, $valores);
            $seccion->save();
            $pagina->touch();

            return $seccion;
        });
    }

    /**
     * @param  array{variante: string, ancla: string|null, superficie: string, efectos: array<array-key, mixed>, datos: array<string, mixed>, visible: bool}  $valores
     */
    public function actualizar(SeccionContenido $seccion, array $valores): void
    {
        DB::transaction(function () use ($seccion, $valores): void {
            $this->asignar($seccion, $seccion->tipo, $valores);
            $seccion->save();
            $seccion->pagina?->touch();
        });
    }

    public function cambiarVisibilidad(SeccionContenido $seccion, bool $visible): void
    {
        $seccion->update(['visible' => $visible]);
        $seccion->pagina?->touch();
    }

    /**
     * @param  list<int>  $ids  Todas las secciones de la página en el nuevo orden.
     */
    public function reordenar(PaginaContenido $pagina, array $ids): void
    {
        DB::transaction(function () use ($pagina, $ids): void {
            $actuales = $pagina->secciones()->lockForUpdate()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

            $ordenados = $ids;
            sort($ordenados);
            $existentes = $actuales;
            sort($existentes);

            if ($ordenados !== $existentes) {
                throw ValidationException::withMessages(['secciones' => 'El nuevo orden debe incluir todas las secciones de la página.']);
            }

            foreach ($ids as $posicion => $id) {
                SeccionContenido::query()->whereKey($id)->update(['orden' => $posicion + 1]);
            }

            $this->auditoria->registrar(
                accion: 'reordenar_secciones',
                modulo: 'contenido',
                entidad: $pagina,
                valoresAnteriores: ['secciones' => $actuales],
                valoresNuevos: ['secciones' => $ids],
                descripcion: "Secciones reordenadas en {$pagina->titulo}",
            );

            $pagina->touch();
        });
    }

    public function eliminar(SeccionContenido $seccion): void
    {
        DB::transaction(function () use ($seccion): void {
            $pagina = $seccion->pagina;
            $seccion->delete();
            $pagina?->touch();
        });
    }

    /**
     * @param  array{variante: string, ancla: string|null, superficie: string, efectos: array<array-key, mixed>, datos: array<string, mixed>, visible: bool}  $valores
     */
    private function asignar(SeccionContenido $seccion, TipoSeccion $tipo, array $valores): void
    {
        $seccion->fill([
            'variante' => in_array($valores['variante'], $tipo->variantes(), true) ? $valores['variante'] : $tipo->variantes()[0],
            'ancla' => $valores['ancla'],
            'superficie' => SuperficieSeccion::from($valores['superficie']),
            'efectos' => EsquemaSecciones::normalizarEfectos($tipo, $valores['efectos']),
            'datos' => EsquemaSecciones::normalizar($tipo, $valores['datos']),
            'visible' => $valores['visible'],
        ]);
    }
}
