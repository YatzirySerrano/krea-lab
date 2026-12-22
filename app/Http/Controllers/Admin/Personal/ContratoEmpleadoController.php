<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\GuardarContratoEmpleadoRequest;
use App\Models\ContratoEmpleado;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Contratos del empleado. El archivo firmado se trata como documento del expediente (permiso de documentos).
 */
class ContratoEmpleadoController extends Controller
{
    public function __construct(private readonly GestionarArchivosPersonal $archivos) {}

    public function store(GuardarContratoEmpleadoRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $empleado, $actor): void {
            $contrato = ContratoEmpleado::query()->create([...$request->datos(), 'empleado_id' => $empleado->id, 'registrado_por' => $actor->id]);

            if ($request->archivo() !== null) {
                $this->archivos->adjuntarContrato($contrato, $request->archivo());
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contrato registrado.']);

        return back();
    }

    public function update(GuardarContratoEmpleadoRequest $request, Empleado $empleado, ContratoEmpleado $contrato): RedirectResponse
    {
        $this->asegurarPertenencia($empleado, $contrato);

        DB::transaction(function () use ($request, $contrato): void {
            $contrato->update($request->datos());

            if ($request->archivo() !== null) {
                $this->archivos->adjuntarContrato($contrato, $request->archivo());
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contrato actualizado.']);

        return back();
    }

    public function descargar(Empleado $empleado, ContratoEmpleado $contrato): StreamedResponse
    {
        $this->asegurarPertenencia($empleado, $contrato);
        Gate::authorize('verDocumentos', $empleado);

        return $this->archivos->descargarContrato($contrato);
    }

    private function asegurarPertenencia(Empleado $empleado, ContratoEmpleado $contrato): void
    {
        abort_unless($contrato->empleado_id === $empleado->id, 404);
    }
}
