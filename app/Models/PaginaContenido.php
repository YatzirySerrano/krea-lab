<?php

namespace App\Models;

use App\Enums\EstadoPagina;
use App\Enums\TipoPagina;
use App\Models\Concerns\Auditable;
use Database\Factories\PaginaContenidoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Página administrable del CMS.
 *
 * Las secciones son el borrador editable; `contenido_publicado` es la instantánea que ve el público.
 *
 * @property int $id
 * @property string $slug
 * @property string $titulo
 * @property TipoPagina $tipo
 * @property EstadoPagina $estado
 * @property list<array{id: int, tipo: string, variante: string, ancla: string|null, superficie: string, efectos: array<string, bool>, datos: array<string, mixed>}>|null $contenido_publicado
 * @property string|null $huella_publicada
 * @property Carbon|null $publicada_en
 * @property int|null $publicada_por
 * @property bool $requiere_aprobacion_legal
 * @property Carbon|null $aprobada_en
 * @property int|null $aprobada_por
 * @property string|null $huella_aprobada
 * @property string|null $seo_titulo
 * @property string|null $seo_descripcion
 * @property int|null $seo_imagen_id
 * @property string|null $seo_canonica
 * @property bool $indexable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaginaContenido extends Model
{
    /** @use HasFactory<PaginaContenidoFactory> */
    use Auditable, HasFactory;

    protected $table = 'paginas_contenido';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['slug', 'titulo', 'tipo', 'requiere_aprobacion_legal', 'seo_titulo', 'seo_descripcion', 'seo_imagen_id', 'seo_canonica', 'indexable'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoPagina::class,
            'estado' => EstadoPagina::class,
            'contenido_publicado' => 'array',
            'publicada_en' => 'datetime',
            'requiere_aprobacion_legal' => 'boolean',
            'aprobada_en' => 'datetime',
            'indexable' => 'boolean',
        ];
    }

    /**
     * La instantánea publicada se audita por su huella, no por su contenido completo.
     *
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return ['contenido_publicado'];
    }

    /**
     * @return HasMany<SeccionContenido, $this>
     */
    public function secciones(): HasMany
    {
        return $this->hasMany(SeccionContenido::class, 'pagina_contenido_id')->orderBy('orden')->orderBy('id');
    }

    /**
     * @return BelongsTo<ArchivoMedio, $this>
     */
    public function imagenSeo(): BelongsTo
    {
        return $this->belongsTo(ArchivoMedio::class, 'seo_imagen_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobada_por');
    }

    /**
     * @param  Builder<PaginaContenido>  $query
     * @return Builder<PaginaContenido>
     */
    public function scopePublicadas(Builder $query): Builder
    {
        return $query->where('estado', EstadoPagina::Publicada)->whereNotNull('contenido_publicado');
    }

    public function estaPublicada(): bool
    {
        return $this->estado === EstadoPagina::Publicada && $this->contenido_publicado !== null;
    }

    /**
     * Una página legal está pendiente mientras su versión publicada no sea la aprobada.
     */
    public function pendienteAprobacion(): bool
    {
        return $this->requiere_aprobacion_legal
            && ($this->aprobada_en === null || $this->huella_aprobada === null || $this->huella_aprobada !== $this->huella_publicada);
    }

    /**
     * Se indexa solo si está publicada, el administrador lo permite y no espera aprobación legal.
     */
    public function esIndexable(): bool
    {
        return $this->estaPublicada() && $this->indexable && ! $this->pendienteAprobacion();
    }
}
