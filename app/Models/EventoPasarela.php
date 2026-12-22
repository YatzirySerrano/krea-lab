<?php

namespace App\Models;

use App\Enums\EstadoProcesamientoEvento;
use App\Enums\PasarelaPago;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Evento recibido de la pasarela; `clave_idempotencia` única descarta duplicados.
 *
 * @property int $id
 * @property PasarelaPago $pasarela
 * @property string $clave_idempotencia
 * @property string $tipo
 * @property string|null $id_cargo_pasarela
 * @property Carbon|null $fecha_evento
 * @property array<string, mixed>|null $carga_util
 * @property EstadoProcesamientoEvento $estado_procesamiento
 * @property Carbon|null $procesado_en
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EventoPasarela extends Model
{
    use RegistroFinanciero;

    protected $table = 'eventos_pasarela';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado_procesamiento', 'procesado_en', 'error'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pasarela' => PasarelaPago::class,
            'fecha_evento' => 'datetime',
            'carga_util' => 'encrypted:array',
            'estado_procesamiento' => EstadoProcesamientoEvento::class,
            'procesado_en' => 'datetime',
        ];
    }
}
