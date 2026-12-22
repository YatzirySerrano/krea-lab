<?php

namespace App\Console\Commands;

use App\Actions\Maquinaria\EvaluarAlertasMantenimiento;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Revisión diaria de planes preventivos (por horas y por días). Idempotente: no duplica alertas abiertas.
 */
#[Signature('krea:revisar-mantenimientos')]
#[Description('Genera alertas de mantenimiento preventivo vencido o próximo, sin duplicados')]
class RevisarMantenimientos extends Command
{
    public function handle(EvaluarAlertasMantenimiento $alertas): int
    {
        $nuevas = $alertas->todas();

        $this->info($nuevas === 1 ? 'Se generó 1 alerta nueva.' : "Se generaron {$nuevas} alertas nuevas.");

        return self::SUCCESS;
    }
}
