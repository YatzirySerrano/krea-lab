<?php

namespace App\Models;

use App\Enums\EstadoVersionReceta;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Versión de receta. Solo un borrador nunca usado es editable (`esEditable()`); el resto es inmutable.
 *
 * Contrato para el bloque de órdenes de producción: al planificar una OP, congelar `version_receta_id`
 * y llamar `marcarUsada()`; desde entonces la versión no puede eliminarse ni editarse.
 *
 * @property int $id
 * @property int $receta_id
 * @property int $numero
 * @property EstadoVersionReceta $estado
 * @property CarbonImmutable|null $vigente_desde
 * @property CarbonImmutable|null $retirada_en
 * @property CarbonImmutable|null $primer_uso_en
 * @property string|null $notas
 * @property int|null $creado_por
 * @property int|null $activada_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class VersionReceta extends Model
{
    use Auditable;

    /**
     * Columnas que pueden cambiar en una versión no editable (ciclo de vida, nunca contenido).
     */
    private const array COLUMNAS_CICLO_VIDA = ['estado', 'vigente_desde', 'retirada_en', 'primer_uso_en', 'activada_por', 'updated_at'];

    protected $table = 'versiones_receta';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = ['receta_id', 'numero', 'notas', 'creado_por'];

    protected static function booted(): void
    {
        static::updating(function (VersionReceta $version): void {
            $original = EstadoVersionReceta::from((string) $version->getRawOriginal('estado'));
            $usada = $version->getRawOriginal('primer_uso_en') !== null;

            if (($original !== EstadoVersionReceta::Borrador || $usada)
                && array_diff(array_keys($version->getDirty()), self::COLUMNAS_CICLO_VIDA) !== []) {
                throw new LogicException('La versión de receta es inmutable; crea una versión nueva.');
            }
        });

        static::deleting(function (VersionReceta $version): void {
            if (! $version->esEditable()) {
                throw new LogicException('Solo se elimina un borrador que nunca se usó.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoVersionReceta::class,
            'numero' => 'integer',
            'vigente_desde' => 'datetime',
            'retirada_en' => 'datetime',
            'primer_uso_en' => 'datetime',
        ];
    }

    public function esEditable(): bool
    {
        return $this->estado === EstadoVersionReceta::Borrador && $this->primer_uso_en === null;
    }

    /**
     * Marca la versión como usada por producción (idempotente). La hace inmutable aunque siga en borrador.
     */
    public function marcarUsada(): void
    {
        if ($this->primer_uso_en !== null) {
            return;
        }

        $this->forceFill(['primer_uso_en' => now()])->save();
    }

    /**
     * @return BelongsTo<Receta, $this>
     */
    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    /**
     * @return HasMany<ComponenteReceta, $this>
     */
    public function componentes(): HasMany
    {
        return $this->hasMany(ComponenteReceta::class, 'version_receta_id')->orderBy('orden')->orderBy('id');
    }

    /**
     * @return HasMany<OperacionReceta, $this>
     */
    public function operaciones(): HasMany
    {
        return $this->hasMany(OperacionReceta::class, 'version_receta_id')->orderBy('secuencia')->orderBy('id');
    }
}
