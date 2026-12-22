<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Enums\TipoDocumentoEmpleado;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\SubirDocumentoEmpleadoRequest;
use App\Models\DocumentoEmpleado;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expediente del empleado: archivos privados, descarga autorizada y auditada.
 */
class DocumentoEmpleadoController extends Controller
{
    public function __construct(private readonly GestionarArchivosPersonal $archivos) {}

    public function store(SubirDocumentoEmpleadoRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->archivos->subirDocumento(
            $empleado,
            $request->archivo(),
            $request->enum('tipo', TipoDocumentoEmpleado::class) ?? TipoDocumentoEmpleado::Otro,
            $request->string('titulo')->trim()->toString(),
            $request->filled('notas') ? $request->string('notas')->trim()->toString() : null,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento agregado al expediente.']);

        return back();
    }

    public function descargar(Empleado $empleado, DocumentoEmpleado $documento): StreamedResponse
    {
        $this->asegurarPertenencia($empleado, $documento);
        Gate::authorize('verDocumentos', $empleado);

        return $this->archivos->descargarDocumento($documento);
    }

    public function destroy(Empleado $empleado, DocumentoEmpleado $documento): RedirectResponse
    {
        $this->asegurarPertenencia($empleado, $documento);
        Gate::authorize('gestionarDocumentos', $empleado);

        $this->archivos->retirarDocumento($documento);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento retirado del expediente.']);

        return back();
    }

    private function asegurarPertenencia(Empleado $empleado, DocumentoEmpleado $documento): void
    {
        abort_unless($documento->empleado_id === $empleado->id, 404);
    }
}
