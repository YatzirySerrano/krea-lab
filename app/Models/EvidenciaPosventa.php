<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Fotografía de evidencia en el disco privado. Solo inserción: la evidencia no se reemplaza ni se borra.
 *
 * @property int $id
 * @property string $evidenciable_type
 * @property int $evidenciable_id
 * @property string $ruta
 * @property string $nombre_original
 * @property string $tipo_mime
 * @property int $tamano_bytes
 * @property int|null $subido_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EvidenciaPosventa extends Model
{
    public const string DISCO = 'local';

    protected $table = 'evidencias_posventa';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La evidencia de posventa es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('La evidencia de posventa es inmutable.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'evidenciable_id' => 'integer',
            'tamano_bytes' => 'integer',
            'subido_por' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function evidenciable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
