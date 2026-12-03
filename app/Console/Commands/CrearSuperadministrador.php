<?php

namespace App\Console\Commands;

use App\Actions\Seguridad\SincronizarCatalogoPermisos;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('krea:crear-superadministrador')]
#[Description('Crea de forma interactiva una cuenta de superadministrador (sin contraseñas predeterminadas)')]
class CrearSuperadministrador extends Command
{
    public function handle(SincronizarCatalogoPermisos $sincronizar, RegistradorAuditoria $auditoria): int
    {
        if (! $this->input->isInteractive()) {
            $this->components->error('Este comando requiere una terminal interactiva: la contraseña no se acepta como argumento.');

            return self::FAILURE;
        }

        $datos = [
            'nombre' => trim(text('Nombre completo', required: true)),
            'correo' => mb_strtolower(trim(text('Correo electrónico', required: true))),
            'password' => password('Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)', required: true),
            'password_confirmation' => password('Confirma la contraseña', required: true),
        ];

        $validador = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->letters()->numbers()->symbols()],
        ], [], [
            'nombre' => 'nombre',
            'correo' => 'correo electrónico',
            'password' => 'contraseña',
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $sincronizar->ejecutar();
        Context::add('origen_auditoria', 'consola');

        $usuario = DB::transaction(function () use ($datos, $auditoria): User {
            $usuario = User::query()->create([
                'name' => $datos['nombre'],
                'email' => $datos['correo'],
                'password' => $datos['password'],
            ]);
            $usuario->forceFill(['email_verified_at' => now(), 'activo' => true])->save();
            $usuario->assignRole(CatalogoPermisos::ROL_SUPERADMINISTRADOR);

            $auditoria->registrar(
                accion: 'asignar_rol',
                modulo: 'seguridad',
                entidad: $usuario,
                valoresNuevos: ['roles' => [CatalogoPermisos::ROL_SUPERADMINISTRADOR]],
                descripcion: 'Superadministrador creado desde consola',
            );

            return $usuario;
        });

        $this->components->info("Superadministrador creado: {$usuario->email}.");
        $this->components->warn('Al iniciar sesión deberá configurar la autenticación de dos factores para acceder al ERP.');

        return self::SUCCESS;
    }
}
