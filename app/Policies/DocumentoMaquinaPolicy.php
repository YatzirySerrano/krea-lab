<?php

namespace App\Policies;

use App\Models\DocumentoMaquina;
use App\Models\User;

/**
 * Descarga de documentos de máquina: quien gestiona documentos descarga todo; quien solo consulta máquinas
 * descarga manuales, garantías y otros, pero no facturas (contienen costos).
 */
class DocumentoMaquinaPolicy
{
    public function descargar(User $usuario, DocumentoMaquina $documento): bool
    {
        if ($usuario->can('maquinaria.documentos.gestionar')) {
            return true;
        }

        return $usuario->can('maquinaria.maquinas.consultar') && ! $documento->tipo->esRestringido();
    }
}
