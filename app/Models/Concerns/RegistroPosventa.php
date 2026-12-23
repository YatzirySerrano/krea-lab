<?php

namespace App\Models\Concerns;

use App\Models\EventoPosventa;
use App\Models\EvidenciaPosventa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/**
 * Registros de posventa y cotizaciones: nunca se eliminan (se rechazan o cancelan) y llevan línea de tiempo y
 * evidencia polimórficas. La base de datos refuerza la regla con un trigger `BEFORE DELETE`.
 *
 * @mixin Model
 */
trait RegistroPosventa
{
    public static function bootRegistroPosventa(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Los registros de posventa no se eliminan: se cancelan.');
        });
    }

    /**
     * @return MorphMany<EventoPosventa, $this>
     */
    public function eventos(): MorphMany
    {
        return $this->morphMany(EventoPosventa::class, 'entidad')->orderBy('id');
    }

    /**
     * @return MorphMany<EvidenciaPosventa, $this>
     */
    public function evidencias(): MorphMany
    {
        return $this->morphMany(EvidenciaPosventa::class, 'evidenciable')->orderBy('id');
    }
}
