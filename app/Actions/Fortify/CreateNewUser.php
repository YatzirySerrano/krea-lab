<?php

namespace App\Actions\Fortify;

use App\Actions\Comercial\GestionarClientes;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * El registro público solo crea cuentas de cliente; nunca otorga acceso al ERP. En la misma transacción crea el
     * registro comercial `clientes` ligado a la cuenta.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            $user->assignRole(CatalogoPermisos::ROL_CLIENTE);
            app(GestionarClientes::class)->crearDesdeUsuario($user);

            return $user;
        });
    }
}
