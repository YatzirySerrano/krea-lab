<?php

namespace App\Models;

use App\Enums\EstadoConteoFisico;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conteo físico de un almacén (o de una ubicación). Al iniciar congela las existencias teóricas en sus líneas;
 * al cerrar genera los ajustes por diferencia mediante el servicio de inventario.
 *
 * @property int $id
 * @property string $folio
 * @property int $almacen_id
 * @property int|null $ubicacion_almacen_id
 * @property EstadoConteoFisico $estado
 * @property string|null $notas
 * @property string|null $motivo_cancelacion
 * @property int|null $creado_por
 * @property int|null $iniciado_por
 * @property Carbon|null $iniciado_en
 * @property int|null $cerrado_por
 * @property Carbon|null $cerrado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConteoFisico extends Model
{
    use Auditable;

    protected $table = 'conteos_fisicos';

    protected string $moduloAuditoria = 'inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['folio', 'almacen_id', 'ubicacion_almacen_id', 'estado', 'notas', 'motivo_cancelacion', 'creado_por', 'iniciado_por', 'iniciado_en', 'cerrado_por', 'cerrado_en'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoConteoFisico::class,
            'iniciado_en' => 'datetime',
            'cerrado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<UbicacionAlmacen, $this>
     */
    public function ubicacion(): BelongsTo
    {
        return $this->belongsTo(UbicacionAlmacen::class, 'ubicacion_almacen_id');
    }

    /**
     * @return HasMany<LineaConteoFisico, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaConteoFisico::class, 'conteo_fisico_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function iniciador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'iniciado_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cerrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }
}
