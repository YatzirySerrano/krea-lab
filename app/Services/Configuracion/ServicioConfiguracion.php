<?php

namespace App\Services\Configuracion;

use App\Models\Configuracion;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Configuracion\DefinicionesConfiguracion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lectura y escritura de configuraciones globales declaradas en DefinicionesConfiguracion.
 */
class ServicioConfiguracion
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * Valores de un grupo (las claves sin valor aparecen como null). Los cifrados no se descifran aquí.
     *
     * @return array<string, string|null>
     */
    public function grupo(string $grupo): array
    {
        $this->asegurarGrupo($grupo);

        $guardados = Cache::rememberForever($this->claveCache($grupo), fn (): array => Configuracion::query()
            ->where('grupo', $grupo)
            ->pluck('valor', 'clave')
            ->all());

        $valores = [];

        foreach (array_keys(DefinicionesConfiguracion::grupos()[$grupo]['campos']) as $clave) {
            $valor = $guardados[$clave] ?? null;
            $valores[$clave] = is_string($valor) ? $valor : null;
        }

        return $valores;
    }

    public function obtener(string $grupo, string $clave): ?string
    {
        if (! DefinicionesConfiguracion::existe($grupo, $clave)) {
            throw new InvalidArgumentException("Configuración no declarada: {$grupo}.{$clave}");
        }

        $valor = $this->grupo($grupo)[$clave];

        if ($valor !== null && (DefinicionesConfiguracion::grupos()[$grupo]['campos'][$clave]['cifrado'] ?? false)) {
            return Crypt::decryptString($valor);
        }

        return $valor;
    }

    /**
     * Guarda los valores validados de un grupo y audita únicamente lo que cambió.
     *
     * @param  array<string, scalar|null>  $valores
     */
    public function guardar(string $grupo, array $valores, User $actor): void
    {
        $this->asegurarGrupo($grupo);
        $campos = DefinicionesConfiguracion::grupos()[$grupo]['campos'];
        $actuales = $this->grupo($grupo);

        DB::transaction(function () use ($grupo, $valores, $actor, $campos, $actuales): void {
            $anteriores = [];
            $nuevos = [];

            foreach ($valores as $clave => $valor) {
                if (! array_key_exists($clave, $campos)) {
                    continue;
                }

                $valor = is_scalar($valor) && trim((string) $valor) !== '' ? trim((string) $valor) : null;
                $cifrado = $campos[$clave]['cifrado'] ?? false;
                $actual = $cifrado && $actuales[$clave] !== null ? Crypt::decryptString($actuales[$clave]) : $actuales[$clave];

                if ($valor === $actual) {
                    continue;
                }

                Configuracion::query()->updateOrCreate(
                    ['grupo' => $grupo, 'clave' => $clave],
                    [
                        'valor' => $cifrado && $valor !== null ? Crypt::encryptString($valor) : $valor,
                        'es_cifrado' => $cifrado,
                        'actualizado_por' => $actor->getKey(),
                    ],
                );

                $anteriores[$clave] = $cifrado ? RegistradorAuditoria::VALOR_OCULTO : $actual;
                $nuevos[$clave] = $cifrado ? RegistradorAuditoria::VALOR_OCULTO : $valor;
            }

            if ($nuevos !== []) {
                $this->auditoria->registrar(
                    accion: 'editar',
                    modulo: 'configuracion',
                    valoresAnteriores: $anteriores,
                    valoresNuevos: $nuevos,
                    descripcion: 'Configuración actualizada: '.DefinicionesConfiguracion::grupos()[$grupo]['etiqueta'],
                    contexto: ['grupo' => $grupo],
                    usuario: $actor,
                );
            }
        });

        Cache::forget($this->claveCache($grupo));
    }

    private function asegurarGrupo(string $grupo): void
    {
        if (! DefinicionesConfiguracion::existe($grupo)) {
            throw new InvalidArgumentException("Grupo de configuración no declarado: {$grupo}");
        }
    }

    private function claveCache(string $grupo): string
    {
        return "krea.configuracion.{$grupo}";
    }
}
