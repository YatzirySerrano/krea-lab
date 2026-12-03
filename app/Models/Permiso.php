<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string $modulo
 * @property string|null $descripcion
 * @property bool $es_sensible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Permiso extends Permission
{
    protected $table = 'permissions';

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'guard_name', 'modulo', 'descripcion', 'es_sensible'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_sensible' => 'boolean',
        ];
    }
}
