<?php

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Enums\MotivoNotaCredito;
use App\Enums\MotivoReembolso;
use App\Enums\TipoMovimientoCaja;
use App\Enums\TipoPagoMostrador;
use App\Models\Cliente;
use App\Models\NotaCredito;
use App\Models\PagoSesionCaja;
use App\Models\Reembolso;
use App\Models\VentaSesionCaja;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;

/*
| Reembolsos con nota de crédito y desde cuentas de caja (RegistrarReembolso): la nota debe ser del mismo cliente y
| venta que el cobro, y el efectivo de una caja solo sale por su sesión abierta.
*/

beforeEach(function () {
    $this->mundo = MundoMostrador::crear();
    $this->sesiones = app(GestionarSesionesCaja::class);
});

function notaDeVentaMostrador(VentaSesionCaja $venta, MundoMostrador $mundo): NotaCredito
{
    $lineaVenta = $venta->venta->lineas()->sole();

    return app(CrearNotaCredito::class)->ejecutar($venta->venta, MotivoNotaCredito::Devolucion, [['linea_venta_id' => $lineaVenta->id, 'cantidad' => '1', 'revendible' => true]], $mundo->finanzas->usuario, (string) Str::uuid());
}

test('a counter payment cannot settle the credit note of another customer or sale', function () {
    $sesion = $this->mundo->abrir();
    $ana = Cliente::factory()->create();
    $beto = Cliente::factory()->create();
    $ventaAna = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), cliente: $ana);
    $ventaBeto = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), cliente: $beto);
    $notaBeto = notaDeVentaMostrador($ventaBeto, $this->mundo);
    $cobroAna = PagoSesionCaja::query()->where('venta_sesion_caja_id', $ventaAna->id)->sole()->pago;

    expect(fn () => app(RegistrarReembolso::class)->ejecutar($cobroAna, 116000, MotivoReembolso::Devolucion, $this->mundo->finanzas->usuario, 'r-ajena', $notaBeto))
        ->toThrow(ValidationException::class, 'La nota de crédito es de otro cliente que el cobro.');

    // Misma persona, otra venta: tampoco.
    $otraVentaAna = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), cliente: $ana);
    $notaOtraAna = notaDeVentaMostrador($otraVentaAna, $this->mundo);

    expect(fn () => app(RegistrarReembolso::class)->ejecutar($cobroAna, 116000, MotivoReembolso::Devolucion, $this->mundo->finanzas->usuario, 'r-otra', $notaOtraAna))
        ->toThrow(ValidationException::class, 'La nota de crédito no corresponde a la venta del cobro.')
        ->and(Reembolso::query()->count())->toBe(0);
});

test('a cash refund from a register goes through its open session, checks the cash and is rejected when the register is closed', function () {
    $sesion = $this->mundo->abrir();
    $venta = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $cobro = PagoSesionCaja::query()->where('venta_sesion_caja_id', $venta->id)->sole()->pago;
    $nota = notaDeVentaMostrador($venta, $this->mundo);
    $this->sesiones->cerrar($sesion, $this->mundo->cajero, 116000, (string) Str::uuid());
    $reembolsar = fn (string $clave) => app(RegistrarReembolso::class)->ejecutar($cobro, 116000, MotivoReembolso::Devolucion, $this->mundo->finanzas->usuario, $clave, $nota);

    expect(fn () => $reembolsar('r-cerrada'))->toThrow(ValidationException::class, 'no tiene una sesión abierta');

    $abierta = $this->mundo->abrir(fondo: 116000);
    $this->sesiones->registrarMovimiento($abierta, TipoMovimientoCaja::Salida, 100000, $this->mundo->finanzas->banco, 'Depósito', $this->mundo->cajero, (string) Str::uuid());

    expect(fn () => $reembolsar('r-sin-efectivo'))->toThrow(ValidationException::class, 'No hay efectivo suficiente');

    $this->sesiones->registrarMovimiento($abierta, TipoMovimientoCaja::Entrada, 100000, $this->mundo->finanzas->banco, 'Cambio', $this->mundo->cajero, (string) Str::uuid());
    $reembolso = $reembolsar('r-ok');
    $enCaja = PagoSesionCaja::query()->where('pago_id', $reembolso->pago_salida_id)->sole();

    expect($enCaja->sesion_caja_id)->toBe($abierta->id)
        ->and($enCaja->venta_sesion_caja_id)->toBe($venta->id)
        ->and($enCaja->tipo)->toBe(TipoPagoMostrador::Reembolso)
        ->and($this->sesiones->saldoActual($this->mundo->finanzas->caja))->toBe(0);
});

test('the manual refund form rejects a credit note of another sale before recording anything', function () {
    $sesion = $this->mundo->abrir();
    $venta = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $otraVenta = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $notaAjena = notaDeVentaMostrador($otraVenta, $this->mundo);
    $cobro = PagoSesionCaja::query()->where('venta_sesion_caja_id', $venta->id)->sole()->pago;

    $this->actingAs($this->mundo->finanzas->usuario)->post(route('admin.finanzas.pagos.reembolsar', $cobro), [
        'monto' => '1160.00', 'motivo' => MotivoReembolso::Devolucion->value, 'nota_credito_id' => $notaAjena->id,
        'descripcion' => 'Devolución', 'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasErrors(['nota_credito_id' => 'La nota de crédito no corresponde a la venta del cobro.']);

    expect(Reembolso::query()->count())->toBe(0);
});
