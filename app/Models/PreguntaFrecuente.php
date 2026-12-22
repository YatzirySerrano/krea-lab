<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\PreguntaFrecuenteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pregunta frecuente en texto plano.
 *
 * @property int $id
 * @property string $pregunta
 * @property string $respuesta
 * @property string|null $categoria
 * @property int $orden
 * @property bool $publicada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PreguntaFrecuente extends Model
{
    /** @use HasFactory<PreguntaFrecuenteFactory> */
    use Auditable, HasFactory;

    protected $table = 'preguntas_frecuentes';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['pregunta', 'respuesta', 'categoria', 'orden', 'publicada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['orden' => 'integer', 'publicada' => 'boolean'];
    }
}
