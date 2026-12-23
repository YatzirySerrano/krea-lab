<?php

namespace App\Console\Commands;

use App\Actions\Tienda\ConciliarIntentosPendientes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;

/**
 * Programado cada minuto (PagosServiceProvider). Concilia con la pasarela antes de liberar.
 */
#[Signature('krea:liberar-reservas')]
#[Description('Libera las reservas de inventario vencidas sin pago y las de pedidos ya cerrados')]
class LiberarReservasVencidas extends Command
{
    public function handle(ConciliarIntentosPendientes $conciliacion): int
    {
        Context::add('origen_auditoria', 'consola');
        $liberadas = $conciliacion->liberarReservasVencidas();
        $this->info("Reservas liberadas: {$liberadas}.");

        return self::SUCCESS;
    }
}
