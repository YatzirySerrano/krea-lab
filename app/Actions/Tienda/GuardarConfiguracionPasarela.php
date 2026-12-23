<?php

namespace App\Actions\Tienda;

use App\Enums\PasarelaPago;
use App\Models\ConfiguracionPasarela;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;

/**
 * Guarda la configuración de Openpay (solo sandbox). Las llaves secretas solo se reemplazan si se capturan (un
 * campo vacío conserva el valor guardado) y nunca se registran: la auditoría solo dice qué campos cambiaron, con
 * los valores de los campos no secretos.
 *
 * @phpstan-type DatosPasarela array{merchant_id: string|null, llave_publica: string|null, llave_privada?: string|null, webhook_usuario: string|null, webhook_password?: string|null, cuenta_financiera_id: int|null, metodo_tarjeta: bool, metodo_tienda: bool, metodo_spei: bool, usar_3ds: bool, minutos_reserva: int|null, horas_vigencia_referencia: int|null}
 */
class GuardarConfiguracionPasarela
{
    private const array SECRETOS = ['llave_privada', 'webhook_password'];

    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * @param  DatosPasarela  $datos
     */
    public function ejecutar(array $datos, User $actor): ConfiguracionPasarela
    {
        return DB::transaction(function () use ($datos, $actor): ConfiguracionPasarela {
            $configuracion = ConfiguracionPasarela::query()
                ->where('pasarela', PasarelaPago::Openpay->value)
                ->where('modo', ConfiguracionPasarela::MODO_SANDBOX)
                ->lockForUpdate()
                ->first()
                ?? (new ConfiguracionPasarela)->forceFill(['pasarela' => PasarelaPago::Openpay, 'modo' => ConfiguracionPasarela::MODO_SANDBOX]);

            foreach (self::SECRETOS as $secreto) {
                if (! isset($datos[$secreto]) || $datos[$secreto] === '') {
                    unset($datos[$secreto]);
                }
            }

            $configuracion->forceFill([...$datos, 'actualizado_por' => $actor->id]);
            $cambiados = array_values(array_diff(array_keys($configuracion->getDirty()), ['actualizado_por', 'updated_at', 'created_at', 'pasarela', 'modo']));
            $configuracion->save();

            if ($cambiados !== []) {
                $publicos = array_diff($cambiados, self::SECRETOS);
                $this->auditoria->registrar(
                    'configurar_pasarela', 'tienda', $configuracion,
                    valoresNuevos: [
                        ...array_intersect_key($configuracion->only($publicos), array_flip($publicos)),
                        'secretos_reemplazados' => array_values(array_intersect($cambiados, self::SECRETOS)),
                    ],
                    descripcion: 'Configuración de la pasarela de pagos actualizada',
                    usuario: $actor,
                );
            }

            return $configuracion;
        });
    }
}
