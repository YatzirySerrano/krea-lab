<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Serie de folios configurable.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string $prefijo
 * @property int $siguiente_numero
 * @property int $longitud
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SecuenciaFolio extends Model
{
    use Auditable;

    protected $table = 'secuencias_folio';

    protected string $moduloAuditoria = 'configuracion';

    /**
     * @var list<string>
     */
    protected $fillable = ['clave', 'nombre', 'prefijo', 'siguiente_numero', 'longitud'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'siguiente_numero' => 'integer',
            'longitud' => 'integer',
        ];
    }
}
