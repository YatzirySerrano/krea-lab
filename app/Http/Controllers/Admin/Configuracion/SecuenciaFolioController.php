<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Configuracion\ActualizarSecuenciaFolioRequest;
use App\Models\SecuenciaFolio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Series de folios. El siguiente número solo puede aumentar para no repetir folios ya emitidos.
 * Los cambios se auditan con el trait `Auditable` de `SecuenciaFolio`.
 */
class SecuenciaFolioController extends Controller
{
    public function index(): Response
    {
        $secuencias = SecuenciaFolio::query()
            ->orderBy('nombre')
            ->get()
            ->map(fn (SecuenciaFolio $secuencia): array => [
                'id' => $secuencia->id,
                'clave' => $secuencia->clave,
                'nombre' => $secuencia->nombre,
                'prefijo' => $secuencia->prefijo,
                'longitud' => $secuencia->longitud,
                'siguiente_numero' => $secuencia->siguiente_numero,
                'siguiente_folio' => self::formatear($secuencia->prefijo, $secuencia->siguiente_numero, $secuencia->longitud),
            ]);

        return Inertia::render('admin/configuracion/folios/Index', [
            'secuencias' => $secuencias,
            'numeroMaximo' => ActualizarSecuenciaFolioRequest::NUMERO_MAXIMO,
        ]);
    }

    public function update(ActualizarSecuenciaFolioRequest $request, SecuenciaFolio $secuencia): RedirectResponse
    {
        $prefijo = $request->string('prefijo')->value();
        $longitud = $request->integer('longitud');
        $siguienteNumero = $request->integer('siguiente_numero');

        DB::transaction(function () use ($secuencia, $prefijo, $longitud, $siguienteNumero): void {
            /** @var SecuenciaFolio $vigente */
            $vigente = SecuenciaFolio::query()->whereKey($secuencia->getKey())->lockForUpdate()->firstOrFail();

            if ($siguienteNumero < $vigente->siguiente_numero) {
                throw ValidationException::withMessages([
                    'siguiente_numero' => "El siguiente número no puede ser menor que el actual ({$vigente->siguiente_numero}): se repetirían folios ya emitidos.",
                ]);
            }

            $vigente->update([
                'prefijo' => $prefijo,
                'longitud' => $longitud,
                'siguiente_numero' => $siguienteNumero,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Serie «{$secuencia->nombre}» actualizada."]);

        return to_route('admin.configuracion.folios.index');
    }

    /**
     * Mismo formato que `GeneradorFolios::siguiente()`.
     */
    private static function formatear(string $prefijo, int $numero, int $longitud): string
    {
        return $prefijo.str_pad((string) $numero, $longitud, '0', STR_PAD_LEFT);
    }
}
