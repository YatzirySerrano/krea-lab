<?php

namespace App\Models;

use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string|null $etiqueta
 * @property string|null $descripcion
 * @property bool $es_sistema
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Rol extends Role
{
    protected $table = 'roles';

    /**
     * `activo` solo cambia mediante `GestionarRoles::cambiarEstado()`.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activo' => true,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'guard_name', 'etiqueta', 'descripcion', 'es_sistema'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_sistema' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function esSuperadministrador(): bool
    {
        return $this->name === CatalogoPermisos::ROL_SUPERADMINISTRADOR;
    }

    public function etiquetaVisible(): string
    {
        return $this->etiqueta ?: $this->name;
    }
}
