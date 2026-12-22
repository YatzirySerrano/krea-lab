<?php

namespace App\Models;

use App\Enums\TipoDocumentoMaquina;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento de una máquina en el disco privado `local`. `ruta` nunca se expone al cliente.
 *
 * @property int $id
 * @property int $maquina_id
 * @property TipoDocumentoMaquina $tipo
 * @property string $nombre
 * @property string $ruta
 * @property string $nombre_original
 * @property string $tipo_mime
 * @property int $tamano_bytes
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class DocumentoMaquina extends Model
{
    use Auditable;

    public const string DISCO = 'local';

    protected $table = 'documentos_maquina';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['maquina_id', 'tipo', 'nombre', 'ruta', 'nombre_original', 'tipo_mime', 'tamano_bytes', 'creado_por'];

    /**
     * @var list<string>
     */
    protected $hidden = ['ruta'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tipo' => TipoDocumentoMaquina::class, 'tamano_bytes' => 'integer'];
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }
}
