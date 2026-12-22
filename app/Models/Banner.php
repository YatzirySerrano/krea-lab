<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\BannerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Anuncio breve de la tienda con vigencia opcional.
 *
 * @property int $id
 * @property string $texto
 * @property string|null $enlace_texto
 * @property string|null $enlace_url
 * @property Carbon|null $inicia_en
 * @property Carbon|null $termina_en
 * @property bool $visible
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Banner extends Model
{
    /** @use HasFactory<BannerFactory> */
    use Auditable, HasFactory;

    protected $table = 'banners';

    protected string $moduloAuditoria = 'contenido';

    /**
     * @var list<string>
     */
    protected $fillable = ['texto', 'enlace_texto', 'enlace_url', 'inicia_en', 'termina_en', 'visible', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
            'visible' => 'boolean',
            'orden' => 'integer',
        ];
    }

    /**
     * Visibles y dentro de su vigencia en este momento.
     *
     * @param  Builder<Banner>  $query
     * @return Builder<Banner>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        $ahora = now();

        return $query->where('visible', true)
            ->where(fn (Builder $q) => $q->whereNull('inicia_en')->orWhere('inicia_en', '<=', $ahora))
            ->where(fn (Builder $q) => $q->whereNull('termina_en')->orWhere('termina_en', '>', $ahora));
    }
}
