<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Enums\TipoDocumentoMaquina;
use App\Http\Controllers\Controller;
use App\Models\DocumentoMaquina;
use App\Models\Maquina;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documentos de máquina en el disco privado. La descarga pasa siempre por la policy (facturas restringidas).
 */
class DocumentoMaquinaController extends Controller
{
    public function store(Request $request, Maquina $maquina): RedirectResponse
    {
        Gate::authorize('maquinaria.documentos.gestionar');

        $datos = $request->validate([
            'tipo' => ['required', Rule::enum(TipoDocumentoMaquina::class)],
            'nombre' => ['nullable', 'string', 'max:160'],
            'archivo' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp,txt,doc,docx,xls,xlsx'],
        ]);

        /** @var UploadedFile $archivo */
        $archivo = $datos['archivo'];
        $ruta = $archivo->store("maquinas/{$maquina->id}", DocumentoMaquina::DISCO);
        abort_if($ruta === false, 500, 'No se pudo guardar el archivo.');

        $original = mb_substr($archivo->getClientOriginalName(), 0, 255);

        DocumentoMaquina::query()->create([
            'maquina_id' => $maquina->id,
            'tipo' => $datos['tipo'],
            'nombre' => is_string($datos['nombre'] ?? null) && $datos['nombre'] !== '' ? $datos['nombre'] : mb_substr(pathinfo($original, PATHINFO_FILENAME), 0, 160),
            'ruta' => $ruta,
            'nombre_original' => $original,
            'tipo_mime' => mb_substr((string) $archivo->getMimeType(), 0, 120),
            'tamano_bytes' => (int) $archivo->getSize(),
            'creado_por' => $request->user()?->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento agregado.']);

        return back();
    }

    public function descargar(Request $request, DocumentoMaquina $documento, RegistradorAuditoria $auditoria): StreamedResponse
    {
        Gate::authorize('descargar', $documento);

        abort_unless(Storage::disk(DocumentoMaquina::DISCO)->exists($documento->ruta), 404);

        $auditoria->registrar(
            accion: 'descargar',
            modulo: 'maquinaria',
            entidad: $documento,
            descripcion: "Descarga de documento «{$documento->nombre}» de la máquina #{$documento->maquina_id}",
        );

        return Storage::disk(DocumentoMaquina::DISCO)->download($documento->ruta, $documento->nombre_original);
    }

    public function destroy(DocumentoMaquina $documento): RedirectResponse
    {
        Gate::authorize('maquinaria.documentos.gestionar');

        $ruta = $documento->ruta;
        DB::transaction(fn () => $documento->delete());
        Storage::disk(DocumentoMaquina::DISCO)->delete($ruta);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento eliminado.']);

        return back();
    }
}
