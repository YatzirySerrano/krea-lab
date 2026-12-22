<?php

namespace App\Enums\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Máquina de estados explícita: cada enum declara sus transiciones en `transicionesPermitidas()`.
 * Toda Action que cambia un estado llama a `asegurarTransicionA()` antes de persistir.
 */
trait MaquinaEstados
{
    /**
     * @return list<self>
     */
    abstract public function transicionesPermitidas(): array;

    abstract public function etiqueta(): string;

    public function puedeTransicionarA(self $destino): bool
    {
        return in_array($destino, $this->transicionesPermitidas(), true);
    }

    /**
     * Mantenerse en el mismo estado siempre es válido (operación idempotente).
     *
     * @throws ValidationException
     */
    public function asegurarTransicionA(self $destino, string $campo = 'estado'): void
    {
        if ($this === $destino) {
            return;
        }

        if (! $this->puedeTransicionarA($destino)) {
            throw ValidationException::withMessages([
                $campo => "No se puede pasar de «{$this->etiqueta()}» a «{$destino->etiqueta()}».",
            ]);
        }
    }

    public function esFinal(): bool
    {
        return $this->transicionesPermitidas() === [];
    }
}
