<?php

namespace App\Services\Auditoria;

use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Punto único de escritura de la bitácora de auditoría.
 *
 * Sanea valores sensibles (con `ClasificadorDatosAuditoria`) antes de persistirlos y adjunta usuario, IP, origen e identificador de correlación.
 */
class RegistradorAuditoria
{
    public const string CLAVE_CORRELACION = 'id_correlacion';

    public const string VALOR_OCULTO = '[OCULTO]';

    public function __construct(
        private readonly Request $request,
        private readonly ClasificadorDatosAuditoria $clasificador,
    ) {}

    /**
     * @param  array<string, mixed>  $valoresAnteriores
     * @param  array<string, mixed>  $valoresNuevos
     * @param  array<string, mixed>  $contexto
     */
    public function registrar(
        string $accion,
        string $modulo,
        ?Model $entidad = null,
        array $valoresAnteriores = [],
        array $valoresNuevos = [],
        ?string $descripcion = null,
        ?string $motivo = null,
        array $contexto = [],
        ?User $usuario = null,
    ): RegistroAuditoria {
        $usuario ??= Auth::user();

        return RegistroAuditoria::query()->create([
            'usuario_id' => $usuario?->getKey(),
            'usuario_nombre' => $usuario?->name,
            'accion' => $accion,
            'modulo' => $modulo,
            'entidad_tipo' => $entidad ? $entidad->getMorphClass() : null,
            'entidad_id' => $entidad ? (string) $entidad->getKey() : null,
            'descripcion' => $descripcion !== null ? Str::limit($descripcion, 250) : null,
            'valores_anteriores' => $valoresAnteriores === [] ? null : $this->sanear($valoresAnteriores, $modulo),
            'valores_nuevos' => $valoresNuevos === [] ? null : $this->sanear($valoresNuevos, $modulo),
            'contexto' => $contexto === [] ? null : $this->sanear($contexto, $modulo),
            'motivo' => $motivo,
            'direccion_ip' => $this->esSolicitudWeb() ? $this->request->ip() : null,
            'agente_usuario' => $this->esSolicitudWeb() ? Str::limit((string) $this->request->userAgent(), 490) : null,
            'id_correlacion' => $this->idCorrelacion(),
            'origen' => $this->origen(),
        ]);
    }

    /**
     * Aplica el clasificador único: secretos, datos personales y sueldos nunca se guardan.
     *
     * @param  array<array-key, mixed>  $valores
     * @return array<array-key, mixed>
     */
    public function sanear(array $valores, string $modulo = '*'): array
    {
        return $this->clasificador->paraGuardar($valores, $modulo);
    }

    public function idCorrelacion(): string
    {
        $id = Context::get(self::CLAVE_CORRELACION);

        if (! is_string($id) || ! Str::isUuid($id)) {
            $id = (string) Str::uuid();
            Context::add(self::CLAVE_CORRELACION, $id);
        }

        return $id;
    }

    private function esSolicitudWeb(): bool
    {
        return ! app()->runningInConsole() || app()->runningUnitTests();
    }

    private function origen(): string
    {
        $origen = Context::get('origen_auditoria');

        if (is_string($origen)) {
            return $origen;
        }

        return app()->runningInConsole() && ! app()->runningUnitTests() ? 'consola' : 'web';
    }
}
