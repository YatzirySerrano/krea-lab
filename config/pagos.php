<?php

/*
| Pagos en línea, carrito y reservas de inventario de la tienda (docs/OPENPAY.md §9).
|
| Infraestructura únicamente: las credenciales de Openpay, los métodos habilitados, la cuenta financiera y los
| tiempos de reserva se administran desde el ERP (`configuraciones_pasarela`). Los valores de abajo son el
| respaldo técnico cuando el ERP no los define; ninguno es un dato comercial (precio, tarifa o política).
*/

$ambienteLocal = in_array(env('APP_ENV', 'production'), ['local', 'testing'], true);

return [

    /*
    | `openpay` o `simulador`. El simulador SOLO existe en local/testing: en cualquier otro ambiente la aplicación
    | se niega a arrancar con él (App\Providers\PagosServiceProvider). Nunca se usa el modo producción de Openpay.
    */
    'pasarela' => env('PAGOS_PASARELA', $ambienteLocal ? 'simulador' : 'openpay'),

    'openpay' => [
        'url_sandbox' => 'https://sandbox-api.openpay.mx',
        'timeout_segundos' => (int) env('OPENPAY_TIMEOUT', 30),

        /*
        | Respaldo por variables de entorno cuando el ERP aún no tiene credenciales (docs/OPENPAY.md §9.2).
        */
        'merchant_id' => env('OPENPAY_MERCHANT_ID'),
        'llave_privada' => env('OPENPAY_PRIVATE_KEY'),
        'llave_publica' => env('OPENPAY_PUBLIC_KEY'),
        'webhook_usuario' => env('OPENPAY_WEBHOOK_USER'),
        'webhook_password' => env('OPENPAY_WEBHOOK_PASSWORD'),

        /* Bibliotecas oficiales de Openpay.js (solo se cargan en el paso de pago del checkout). */
        'js' => 'https://js.openpay.mx/openpay.v1.min.js',
        'js_antifraude' => 'https://js.openpay.mx/openpay-data.v1.min.js',
    ],

    'reservas' => [
        /* Minutos que una reserva de inventario espera un pago con tarjeta antes de liberarse. */
        'minutos_tarjeta' => 30,
        /* Horas que una referencia de pago (tienda o SPEI) mantiene la reserva y está vigente. */
        'horas_referencia' => 48,
    ],

    'carrito' => [
        'cantidad_maxima_por_linea' => 99,
        'lineas_maximas' => 50,
        /* Días que se conserva un carrito de invitado sin actividad. */
        'dias_vigencia_invitado' => 30,
        'cookie' => 'krea_carrito',
    ],

    'webhook' => [
        /* Solicitudes por minuto aceptadas por IP en POST /webhooks/openpay. */
        'solicitudes_por_minuto' => 120,
    ],
];
