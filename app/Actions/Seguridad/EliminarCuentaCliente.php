<?php

namespace App\Actions\Seguridad;

use App\Models\Carrito;
use App\Models\Cliente;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Eliminación de cuenta por autoservicio (solo clientes; el personal se desactiva desde el ERP).
 *
 * El historial comercial (pedidos, ventas, pagos, posventa) se conserva: es obligación del negocio y alimenta los
 * indicadores. En una sola transacción:
 *
 * 1. El cliente se **desliga** de la cuenta y se **anonimiza**: nombre genérico, sin correo, teléfono, datos fiscales
 *    ni notas; queda inactivo. Sus direcciones guardadas se eliminan. Las copias de dirección dentro de pedidos ya
 *    emitidos se conservan como parte del documento comercial.
 * 2. Se eliminan carritos, passkeys y sesiones de la cuenta.
 * 3. La cuenta se borra si nada la referencia; si aparece como autora en registros históricos (p. ej. `creado_por`
 *    de sus pedidos) se **anonimiza y desactiva** en su lugar: correo inservible, contraseña aleatoria, sin 2FA.
 *
 * La bitácora registra el evento sin datos personales.
 */
class EliminarCuentaCliente
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function ejecutar(User $usuario): void
    {
        DB::transaction(function () use ($usuario): void {
            /** @var Cliente|null $cliente */
            $cliente = Cliente::query()->where('usuario_id', $usuario->id)->lockForUpdate()->first();

            if ($cliente !== null) {
                $cliente->direcciones()->delete();
                $cliente->forceFill([
                    'usuario_id' => null,
                    'nombre' => "Cliente eliminado #{$cliente->id}",
                    'correo' => null,
                    'telefono' => null,
                    'rfc' => null,
                    'razon_social' => null,
                    'regimen_fiscal' => null,
                    'codigo_postal_fiscal' => null,
                    'uso_cfdi' => null,
                    'notas' => null,
                    'activo' => false,
                ])->saveQuietly();
            }

            Carrito::query()->where('usuario_id', $usuario->id)->delete();
            $usuario->passkeys()->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->id)->delete();

            $borrada = $this->borrarSiNoTieneHistorial($usuario);

            if (! $borrada) {
                $usuario->forceFill([
                    'name' => 'Cuenta eliminada',
                    'email' => "cuenta-eliminada-{$usuario->id}@eliminada.invalid",
                    'email_verified_at' => null,
                    'password' => Hash::make(Str::random(64)),
                    'activo' => false,
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'remember_token' => null,
                ])->saveQuietly();
                $usuario->syncRoles([]);
            }

            $this->auditoria->registrar(
                accion: 'eliminar_cuenta',
                modulo: 'seguridad',
                valoresNuevos: ['usuario_id' => $usuario->id, 'cliente_id' => $cliente?->id, 'resultado' => $borrada ? 'borrada' : 'anonimizada'],
                descripcion: 'Eliminación de cuenta por autoservicio',
                usuario: null,
            );
        });
    }

    private function borrarSiNoTieneHistorial(User $usuario): bool
    {
        try {
            DB::transaction(fn () => $usuario->deleteQuietly());

            return true;
        } catch (QueryException) {
            return false;
        }
    }
}
