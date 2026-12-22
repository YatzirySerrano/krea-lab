<?php

use App\Actions\Finanzas\AplicarPago;
use App\Enums\MetodoPago;
use App\Models\AplicacionPago;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Finanzas\MundoFinanciero;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

/*
| Concurrencia real (FINANCIAL_RULES §14.13): varios procesos aplican el mismo pago al mismo documento. El bloqueo
| pago → documento (`lockForUpdate`) impide sobreaplicar. Solo con MySQL:
| DB_CONNECTION=mysql DB_DATABASE=<base aislada> DB_URL= php artisan test --group=mysql
*/

test('concurrent applications never over-apply a payment or a document', function () {
    $mundo = MundoFinanciero::crear();
    $pago = $mundo->cobrar($mundo->pedido(), 1000000, $mundo->banco, MetodoPago::Transferencia, 'anticipo-grande');
    $venta = $mundo->entregar($mundo->pedido());
    $documento = $mundo->documentoDe($venta);

    $procesos = 4;
    $intentosPorProceso = 10;
    $hijos = [];

    DB::disconnect();

    for ($i = 0; $i < $procesos; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            for ($j = 0; $j < $intentosPorProceso; $j++) {
                try {
                    app(AplicarPago::class)->ejecutar(Pago::query()->findOrFail($pago->id), DocumentoSaldo::query()->findOrFail($documento->id), 5000);
                } catch (ValidationException) {
                    // Saldo agotado: es el resultado esperado.
                }
            }

            DB::disconnect();
            posix_kill(getmypid(), SIGKILL);
        }

        $hijos[] = $pid;
    }

    foreach ($hijos as $pid) {
        pcntl_waitpid($pid, $estado);
    }

    DB::reconnect();

    expect(AplicacionPago::query()->where('documento_saldo_id', $documento->id)->count())->toBe(23)
        ->and((int) AplicacionPago::query()->where('documento_saldo_id', $documento->id)->sum('monto_centavos'))->toBe(115000)
        ->and($documento->fresh()->saldo_centavos)->toBe(1000)
        ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(1000000 - 115000);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
