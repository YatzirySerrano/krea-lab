<?php

namespace App\Providers;

use App\Models\Cliente;
use App\Models\DocumentoSaldo;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TransferenciaInterna;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * Núcleo comercial y financiero.
 *
 * Mapa morfológico: alias en español para los modelos de este módulo que aparecen en columnas polimórficas
 * (`origen_type`, `contraparte_type` de documentos, pagos, movimientos financieros y de inventario).
 * Se usa `morphMap` (no `enforceMorphMap`) para no alterar el tipo guardado por otros módulos: los modelos sin
 * alias (p. ej. `Proveedor`, `RecepcionCompra`) siguen guardándose con su nombre de clase.
 */
class ComercialFinanzasServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, class-string>
     */
    public const array MAPA_MORFOLOGICO = [
        'cliente' => Cliente::class,
        'pedido' => Pedido::class,
        'venta' => Venta::class,
        'nota_credito' => NotaCredito::class,
        'pago' => Pago::class,
        'transferencia_interna' => TransferenciaInterna::class,
        'documento_saldo' => DocumentoSaldo::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MAPA_MORFOLOGICO);
    }
}
