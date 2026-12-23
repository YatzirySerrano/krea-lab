<?php

namespace App\Services\Reportes;

use App\Models\User;
use App\Services\Reportes\Compras\ComprasPorProveedor;
use App\Services\Reportes\Finanzas\AntiguedadPorCobrar;
use App\Services\Reportes\Finanzas\AntiguedadPorPagar;
use App\Services\Reportes\Inventario\ExistenciasPorLote;
use App\Services\Reportes\Inventario\ExistenciasValoradas;
use App\Services\Reportes\Inventario\Kardex;
use App\Services\Reportes\Inventario\RotacionInventario;
use App\Services\Reportes\Personal\AsistenciaPorEmpleado;
use App\Services\Reportes\Personal\SolicitudesAusencia;
use App\Services\Reportes\Posventa\DevolucionesPorMotivo;
use App\Services\Reportes\Posventa\ReclamacionesGarantia;
use App\Services\Reportes\Produccion\OrdenesPorEstado;
use App\Services\Reportes\Produccion\OrdenesProduccion;
use App\Services\Reportes\Produccion\UsoMaquinas;
use App\Services\Reportes\Ventas\CobrosPorMetodo;
use App\Services\Reportes\Ventas\VentasPorCanal;
use App\Services\Reportes\Ventas\VentasPorCategoria;
use App\Services\Reportes\Ventas\VentasPorCliente;
use App\Services\Reportes\Ventas\VentasPorProducto;
use App\Services\Reportes\Ventas\VentasPorVendedor;

/**
 * Registro de los reportes del ERP, en el orden del índice. Agregar un reporte = una clase y una línea aquí.
 */
class CatalogoReportes
{
    /** @var list<class-string<Reporte>> */
    private const array REPORTES = [
        VentasPorCanal::class,
        VentasPorProducto::class,
        VentasPorCategoria::class,
        VentasPorCliente::class,
        VentasPorVendedor::class,
        CobrosPorMetodo::class,
        AntiguedadPorCobrar::class,
        AntiguedadPorPagar::class,
        ComprasPorProveedor::class,
        ExistenciasValoradas::class,
        Kardex::class,
        RotacionInventario::class,
        ExistenciasPorLote::class,
        OrdenesPorEstado::class,
        OrdenesProduccion::class,
        UsoMaquinas::class,
        DevolucionesPorMotivo::class,
        ReclamacionesGarantia::class,
        AsistenciaPorEmpleado::class,
        SolicitudesAusencia::class,
    ];

    /**
     * @return list<Reporte>
     */
    public function todos(): array
    {
        return array_map(fn (string $clase): Reporte => app($clase), self::REPORTES);
    }

    public function buscar(string $clave): ?Reporte
    {
        foreach ($this->todos() as $reporte) {
            if ($reporte->clave() === $clave) {
                return $reporte;
            }
        }

        return null;
    }

    /**
     * @return list<Reporte>
     */
    public function disponiblesPara(User $usuario): array
    {
        return array_values(array_filter($this->todos(), fn (Reporte $r): bool => $r->puedeConsultar($usuario)));
    }
}
