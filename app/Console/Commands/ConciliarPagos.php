<?php

namespace App\Console\Commands;

use App\Actions\Tienda\ConciliarIntentosPendientes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;

/**
 * Programado cada 15 minutos (PagosServiceProvider): recupera webhooks perdidos consultando la pasarela.
 */
#[Signature('krea:conciliar-pagos')]
#[Description('Re-consulta en la pasarela los intentos de pago pendientes y aplica los confirmados')]
class ConciliarPagos extends Command
{
    public function handle(ConciliarIntentosPendientes $conciliacion): int
    {
        Context::add('origen_auditoria', 'consola');
        $resultado = $conciliacion->conciliar();
        $this->info("Intentos revisados: {$resultado['revisados']}; completados: {$resultado['completados']}; con error: {$resultado['errores']}.");

        return self::SUCCESS;
    }
}
