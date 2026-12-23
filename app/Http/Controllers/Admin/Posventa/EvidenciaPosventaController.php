<?php

namespace App\Http\Controllers\Admin\Posventa;

use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Http\Controllers\Controller;
use App\Models\Devolucion;
use App\Models\EvidenciaPosventa;
use App\Models\ReclamacionGarantia;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga autorizada de evidencia en el ERP: requiere consultar el registro al que pertenece.
 */
class EvidenciaPosventaController extends Controller
{
    public function descargar(Request $request, EvidenciaPosventa $evidencia, GestionarEvidenciasPosventa $evidencias): StreamedResponse
    {
        $registro = $evidencia->evidenciable;
        abort_unless($registro instanceof Devolucion || $registro instanceof ReclamacionGarantia, 404);
        Gate::authorize('view', $registro);
        /** @var User $usuario */
        $usuario = $request->user();

        return $evidencias->descargar($evidencia, $usuario);
    }
}
