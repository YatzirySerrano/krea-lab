<?php

use App\Actions\Tienda\IniciarPagoPedido;
use App\Actions\Tienda\ReembolsarPagoEnPasarela;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoIntentoPago;
use App\Enums\MotivoReembolso;
use App\Models\IntentoPago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\ResultadoReembolso;
use App\Services\Pagos\SimuladorPasarela;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require_once __DIR__.'/../Feature/Tienda/AyudasCompra.php';

uses(TestCase::class, DatabaseMigrations::class);

/*
| Pagos y reembolsos simultáneos con procesos reales (pcntl_fork) sobre MySQL: el bloqueo del pedido y del cobro
| serializa las solicitudes, de modo que dos reembolsos del mismo cargo no llegan ambos a la pasarela y dos envíos
| del pago no abren dos referencias. Solo con MySQL: DB_CONNECTION=mysql DB_DATABASE=<base aislada> DB_URL=
*/

/**
 * Simulador que deja constancia de cada reembolso en un archivo (compartido entre procesos) y tarda en responder,
 * para que la segunda solicitud llegue mientras la primera sigue en la pasarela.
 */
final class SimuladorReembolsoLento extends SimuladorPasarela
{
    public function __construct(private readonly string $bitacora)
    {
        parent::__construct();
    }

    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso
    {
        file_put_contents($this->bitacora, getmypid().PHP_EOL, FILE_APPEND | LOCK_EX);
        usleep(400_000);

        return parent::reembolsarCargo($idCargoPasarela, $montoCentavos, $motivo);
    }
}

function pedidoEnLineaParaConcurrencia(): Pedido
{
    test()->actingAs(comprador())->post(route('tienda.carrito.lineas.store'), ['variante_id' => varianteEnVenta(15000, '3')->id, 'cantidad' => 1])->assertSessionHasNoErrors();
    test()->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => recogerEnTienda()->id, 'acepta_terminos' => true])->assertSessionHasNoErrors();

    return Pedido::query()->latest('id')->firstOrFail();
}

/**
 * @param  list<Closure(): void>  $tareas
 */
function enProcesosSimultaneos(array $tareas): void
{
    $hijos = [];
    DB::disconnect();

    foreach ($tareas as $tarea) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            try {
                $tarea();
            } catch (ValidationException) {
                // La solicitud que pierde recibe un rechazo de validación.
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
}

test('two simultaneous refunds of the same card charge reach the gateway only once', function () {
    pasarelaLista();
    $pedido = pedidoEnLineaParaConcurrencia();
    test()->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);
    $intento = IntentoPago::query()->where('pedido_id', $pedido->id)->sole();
    $finanzas = User::factory()->conRol('finanzas')->create();

    $bitacora = tempnam(sys_get_temp_dir(), 'reembolsos');
    app()->instance(PasarelaPagos::class, new SimuladorReembolsoLento($bitacora));

    $reembolsar = fn () => app(ReembolsarPagoEnPasarela::class)->ejecutar(
        IntentoPago::query()->findOrFail($intento->id), 15000, MotivoReembolso::Cancelacion, 'Simultáneo', User::query()->findOrFail($finanzas->id), (string) Str::uuid(),
    );
    enProcesosSimultaneos([$reembolsar, $reembolsar]);

    $llamadas = array_filter(explode(PHP_EOL, (string) file_get_contents($bitacora)));
    unlink($bitacora);

    expect($llamadas)->toHaveCount(1)
        ->and(Reembolso::query()->where('estado', '!=', EstadoReembolso::Fallido)->count())->toBe(1)
        ->and(Reembolso::query()->sole()->estado)->toBe(EstadoReembolso::Procesado);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');

test('two simultaneous payment submissions of the same order open a single bank transfer reference', function () {
    pasarelaLista();
    $pedido = pedidoEnLineaParaConcurrencia();

    $pagar = fn () => app(IniciarPagoPedido::class)->ejecutar(Pedido::query()->findOrFail($pedido->id), MetodoIntentoPago::Spei, '127.0.0.1', 'http://localhost/regreso');
    enProcesosSimultaneos([$pagar, $pagar]);

    expect(IntentoPago::query()->where('pedido_id', $pedido->id)->count())->toBe(1)
        ->and(IntentoPago::query()->where('pedido_id', $pedido->id)->whereNotNull('id_cargo_pasarela')->count())->toBe(1);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
