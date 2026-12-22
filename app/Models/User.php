<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Permisos\CatalogoPermisos;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Models\Permission as PermisoSpatie;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $activo
 * @property Carbon|null $ultimo_acceso_en
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'roles', 'permissions'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    use HasRoles {
        hasPermissionTo as protected tienePermisoPorRoles;
    }

    protected string $moduloAuditoria = 'seguridad';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activo' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'activo' => 'boolean',
            'ultimo_acceso_en' => 'datetime',
        ];
    }

    /**
     * Atributos que cambian con frecuencia y no aportan a la auditoría.
     *
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return ['ultimo_acceso_en', 'two_factor_confirmed_at'];
    }

    /**
     * Una cuenta desactivada no posee permisos por ninguna vía (incluido el Gate::before de Spatie,
     * que se ejecuta antes que el de la aplicación).
     *
     * @param  string|int|Permission|\BackedEnum  $permission
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        if (! $this->activo) {
            return false;
        }

        return $this->tienePermisoPorRoles($permission, $guardName);
    }

    /**
     * Solo los roles activos otorgan permisos; un rol restringido conserva sus asignaciones.
     */
    protected function hasPermissionViaRole(Permission $permission): bool
    {
        $idsActivos = $this->rolesActivos()->pluck('id');

        return $permission->roles->pluck('id')->intersect($idsActivos)->isNotEmpty();
    }

    /**
     * @return Collection<int, PermisoSpatie>
     */
    public function getPermissionsViaRoles(): Collection
    {
        $this->loadMissing('roles.permissions');

        return $this->rolesActivos()
            ->flatMap(fn (Rol $rol): Collection => $rol->permissions->toBase())
            ->sort()->values();
    }

    /**
     * @return Collection<int, Rol>
     */
    private function rolesActivos(): Collection
    {
        return $this->loadMissing('roles')->roles->toBase()
            ->filter(fn ($rol): bool => $rol instanceof Rol && $rol->activo)
            ->values();
    }

    public function esSuperadministrador(): bool
    {
        return $this->hasRole(CatalogoPermisos::ROL_SUPERADMINISTRADOR);
    }

    public function tieneAccesoErp(): bool
    {
        return $this->activo && $this->can(CatalogoPermisos::ACCESO_ERP);
    }

    public function tieneDosFactoresConfirmado(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Usuarios con al menos un rol distinto de cliente (personal interno).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeInternos(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $q) => $q->where('name', '!=', CatalogoPermisos::ROL_CLIENTE));
    }
}
