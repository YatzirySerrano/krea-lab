<?php

namespace Tests\Feature\PuntoVenta;

use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Actions\PuntoVenta\RegistrarVentaMostrador;
use App\Enums\MetodoPago;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\VentaSesionCaja;
use Illuminate\Support\Str;
use Tests\Feature\Finanzas\MundoFinanciero;

/**
 * Mundo de mostrador sobre `MundoFinanciero` (CAJA, BANCO, producto P a 116 000 con IVA incluido, 10 unidades a
 * CPP 40 000). La caja usa la cuenta CAJA como efectivo y BANCO para tarjeta y transferencia. Importes ilustrativos.
 */
final class MundoMostrador
{
    public MundoFinanciero $finanzas;

    public Caja $caja;

    public User $cajero;

    public static function crear(): self
    {
        $mundo = new self;
        $mundo->finanzas = MundoFinanciero::crear();
        $mundo->caja = Caja::factory()->create([
            'nombre' => 'Mostrador 1',
            'almacen_id' => $mundo->finanzas->almacen->id,
            'cuenta_efectivo_id' => $mundo->finanzas->caja->id,
            'cuenta_tarjeta_id' => $mundo->finanzas->banco->id,
            'cuenta_transferencia_id' => $mundo->finanzas->banco->id,
        ]);
        $mundo->cajero = User::factory()->conRol('ventas')->create();

        return $mundo;
    }

    public function abrir(int $fondo = 0, ?User $usuario = null, ?Caja $caja = null, ?string $notas = null): SesionCaja
    {
        return app(GestionarSesionesCaja::class)->abrir($caja ?? $this->caja, $usuario ?? $this->cajero, $fondo, (string) Str::uuid(), $notas);
    }

    /**
     * @param  list<array{metodo: MetodoPago, monto_centavos?: int|null, recibido_centavos?: int|null, referencia?: string|null}>  $pagos
     * @param  list<string>  $cupones
     */
    public function vender(
        SesionCaja $sesion,
        array $pagos,
        string $cantidad = '1',
        ?VarianteProducto $variante = null,
        int $descuentoManual = 0,
        array $cupones = [],
        ?Cliente $cliente = null,
        ?User $usuario = null,
        ?string $clave = null,
    ): VentaSesionCaja {
        return app(RegistrarVentaMostrador::class)->ejecutar(
            $sesion,
            [['variante' => ($variante ?? $this->finanzas->variante)->load('producto'), 'cantidad' => $cantidad, 'descuento_manual_centavos' => $descuentoManual]],
            $pagos,
            $usuario ?? $this->cajero,
            $clave ?? (string) Str::uuid(),
            $cliente,
            $cupones,
        );
    }

    /**
     * @return list<array{metodo: MetodoPago, recibido_centavos: int}>
     */
    public static function efectivo(int $recibido): array
    {
        return [['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => $recibido]];
    }
}
