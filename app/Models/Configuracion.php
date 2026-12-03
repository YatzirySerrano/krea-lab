<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $grupo
 * @property string $clave
 * @property string|null $valor
 * @property bool $es_cifrado
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Configuracion extends Model
{
    protected $table = 'configuraciones';

    /**
     * @var list<string>
     */
    protected $fillable = ['grupo', 'clave', 'valor', 'es_cifrado', 'actualizado_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_cifrado' => 'boolean',
        ];
    }
}
