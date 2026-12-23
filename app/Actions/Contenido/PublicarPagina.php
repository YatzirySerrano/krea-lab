<?php

namespace App\Actions\Contenido;

use App\Enums\EstadoPagina;
use App\Models\PaginaContenido;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Contenido\SerializadorContenido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica el borrador de una página como instantánea inmutable hasta la siguiente publicación.
 *
 * En páginas legales, publicar una versión distinta de la aprobada deja la página «pendiente de aprobación»
 * (se muestra con aviso y sin indexar) hasta que alguien con `contenido.legales.aprobar` la apruebe.
 */
class PublicarPagina
{
    public function __construct(
        private readonly SerializadorContenido $serializador,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    public function publicar(PaginaContenido $pagina, ?User $actor): void
    {
        DB::transaction(function () use ($pagina, $actor): void {
            $pagina = PaginaContenido::query()->lockForUpdate()->findOrFail($pagina->id);
            $instantanea = $this->serializador->instantanea($pagina);

            if ($instantanea === []) {
                throw ValidationException::withMessages(['pagina' => 'Agrega al menos una sección visible antes de publicar.']);
            }

            $huella = SerializadorContenido::huella($instantanea);
            $huellaAnterior = $pagina->huella_publicada;

            $pagina->forceFill([
                'estado' => EstadoPagina::Publicada,
                'contenido_publicado' => $instantanea,
                'huella_publicada' => $huella,
                'publicada_en' => now(),
                'publicada_por' => $actor?->id,
            ])->save();

            $this->auditoria->registrar(
                accion: 'publicar',
                modulo: 'contenido',
                entidad: $pagina,
                valoresAnteriores: ['huella_publicada' => $huellaAnterior],
                valoresNuevos: ['huella_publicada' => $huella, 'secciones' => count($instantanea)],
                descripcion: "Página publicada: {$pagina->titulo}",
                contexto: ['pendiente_aprobacion' => $pagina->pendienteAprobacion()],
            );
        });
    }

    public function despublicar(PaginaContenido $pagina): void
    {
        if ($pagina->estado !== EstadoPagina::Publicada) {
            throw ValidationException::withMessages(['pagina' => 'La página no está publicada.']);
        }

        DB::transaction(function () use ($pagina): void {
            $pagina->forceFill(['estado' => EstadoPagina::Borrador])->save();

            $this->auditoria->registrar(
                accion: 'despublicar',
                modulo: 'contenido',
                entidad: $pagina,
                descripcion: "Página despublicada: {$pagina->titulo}",
            );
        });
    }

    /**
     * Aprueba la versión publicada de una página legal. Se registra quién y qué versión (huella).
     */
    public function aprobarLegal(PaginaContenido $pagina, User $actor): void
    {
        if (! $pagina->requiere_aprobacion_legal) {
            throw ValidationException::withMessages(['pagina' => 'Esta página no requiere aprobación legal.']);
        }

        if (! $pagina->estaPublicada() || $pagina->huella_publicada === null) {
            throw ValidationException::withMessages(['pagina' => 'Publica la página antes de aprobarla: se aprueba la versión publicada.']);
        }

        if (! $pagina->pendienteAprobacion()) {
            return;
        }

        DB::transaction(function () use ($pagina, $actor): void {
            $pagina->forceFill([
                'aprobada_en' => now(),
                'aprobada_por' => $actor->id,
                'huella_aprobada' => $pagina->huella_publicada,
            ])->save();

            $this->auditoria->registrar(
                accion: 'aprobar_legal',
                modulo: 'contenido',
                entidad: $pagina,
                valoresNuevos: ['huella_aprobada' => $pagina->huella_publicada],
                descripcion: "Página legal aprobada: {$pagina->titulo}",
            );
        });
    }
}
