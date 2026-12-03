<?php

namespace App\Console\Commands;

use App\Actions\Seguridad\SincronizarCatalogoPermisos;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
            $this->components->error('Este comando requiere una terminal interactiva.');

            return self::FAILURE;
        }

        $sincronizar->ejecutar();

        $nombre = text('Nombre completo', required: true, validate: ['nombre' => 'string|max:255']);
        $correo = text('Correo electrónico', required: true, validate: ['correo' => 'email|max:255|unique:users,email']);
        $contrasena = password('Contraseña (mínimo 12 caracteres, mayúsculas, números y símbolos)', required: true);
        $confirmacion = password('Confirma la contraseña', required: true);

        $validador = Validator::make(
            ['password' => $contrasena, 'password_confirmation' => $confirmacion],
            ['password' => ['required', 'confirmed', Password::min(12)->mixedCase()->letters()->numbers()->symbols()]],
        );

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $usuario = DB::transaction(function () use ($nombre, $correo, $contrasena, $auditoria): User {
            $usuario = User::query()->create([
                'name' => $nombre,
                'email' => mb_strtolower($correo),
                'password' => $contrasena,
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
