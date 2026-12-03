<?php

namespace App\Providers;

use App\Listeners\AuditarEventosAutenticacion;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Policies\RegistroAuditoriaPolicy;
use App\Policies\RolPolicy;
use App\Policies\UsuarioPolicy;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurarAutorizacion();

        Event::subscribe(AuditarEventosAutenticacion::class);
    }

    /**
     * Políticas por recurso y acceso total del superadministrador a los permisos del catálogo.
     *
     * El bypass solo aplica a nombres del catálogo; las reglas de las policies (p. ej. roles de
     * sistema o bitácora inmutable) se siguen evaluando para todos.
     */
    protected function configurarAutorizacion(): void
    {
        Gate::policy(User::class, UsuarioPolicy::class);
        Gate::policy(Rol::class, RolPolicy::class);
        Gate::policy(RegistroAuditoria::class, RegistroAuditoriaPolicy::class);

        Gate::before(function (User $usuario, string $habilidad): ?bool {
            if (! $usuario->activo) {
                return false;
            }

            return CatalogoPermisos::existe($habilidad) && $usuario->esSuperadministrador() ? true : null;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Route::resourceVerbs(['create' => 'crear', 'edit' => 'editar']);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
