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
 * Sanea valores sensibles antes de persistirlos y adjunta usuario, IP, origen e identificador de correlación.
 */
class RegistradorAuditoria
{
    public const string CLAVE_CORRELACION = 'id_correlacion';

    public const string VALOR_OCULTO = '[OCULTO]';

    /**
     * Fragmentos de clave cuyos valores nunca se registran.
     *
     * @var list<string>
     */
    private const array CLAVES_SENSIBLES = [
        'password', 'contrasena', 'token', 'secret', 'secreto', 'llave_privada', 'private_key',
        'two_factor', 'recovery_code', 'cvv', 'cvc', 'numero_tarjeta', 'card_number', 'api_key',
    ];

    public function __construct(private readonly Request $request) {}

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
            'valores_anteriores' => $valoresAnteriores === [] ? null : $this->sanear($valoresAnteriores),
            'valores_nuevos' => $valoresNuevos === [] ? null : $this->sanear($valoresNuevos),
            'contexto' => $contexto === [] ? null : $this->sanear($contexto),
            'motivo' => $motivo,
            'direccion_ip' => $this->esSolicitudWeb() ? $this->request->ip() : null,
            'agente_usuario' => $this->esSolicitudWeb() ? Str::limit((string) $this->request->userAgent(), 490) : null,
            'id_correlacion' => $this->idCorrelacion(),
            'origen' => $this->origen(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $valores
     * @return array<string, mixed>
     */
    public function sanear(array $valores): array
    {
        $saneados = [];

        foreach ($valores as $clave => $valor) {
            if ($this->esClaveSensible((string) $clave)) {
                $saneados[$clave] = self::VALOR_OCULTO;

                continue;
            }

            $saneados[$clave] = is_array($valor) ? $this->sanear($valor) : $valor;
        }

        return $saneados;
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

    private function esClaveSensible(string $clave): bool
    {
        $clave = Str::lower($clave);

        foreach (self::CLAVES_SENSIBLES as $fragmento) {
            if (str_contains($clave, $fragmento)) {
                return true;
            }
        }

        return false;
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
