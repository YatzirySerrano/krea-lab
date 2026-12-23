<?php

namespace App\Console\Commands;

use App\Support\Exportacion\ArchivosExportacion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Borra del disco privado las exportaciones vencidas (archivo y ficha). Pensado para correr cada hora.
 */
#[Signature('krea:depurar-exportaciones')]
#[Description('Elimina los archivos de exportación de reportes cuya vigencia terminó')]
class DepurarExportaciones extends Command
{
    public function handle(ArchivosExportacion $archivos): int
    {
        $borradas = $archivos->depurar();

        $this->info($borradas === 1 ? 'Se eliminó 1 exportación vencida.' : "Se eliminaron {$borradas} exportaciones vencidas.");

        return self::SUCCESS;
    }
}
