<?php

/*
| Cabeceras de seguridad HTTP y límites de abuso (docs/SECURITY.md). Infraestructura, no datos comerciales.
*/

return [

    'csp' => [
        'habilitada' => (bool) env('CSP_HABILITADA', true),

        /*
        | Envía `Content-Security-Policy-Report-Only` en lugar de aplicar la política. Útil en staging para detectar
        | dominios faltantes (p. ej. los de Openpay, NO VERIFICADOS) sin romper el checkout.
        */
        'solo_reporte' => (bool) env('CSP_SOLO_REPORTE', false),

        /* URI que recibe los reportes de violaciones (`report-uri`). Vacío: sin reportes. */
        'uri_reporte' => env('CSP_URI_REPORTE'),

        /* Orígenes adicionales para imágenes (p. ej. un bucket S3 o CDN), separados por espacios. */
        'origenes_imagenes' => array_values(array_filter(explode(' ', (string) env('CSP_ORIGENES_IMAGENES', '')))),

        /*
        | Orígenes de Openpay permitidos SOLO en el paso de pago del checkout (docs/OPENPAY.md §3.1–3.2, §9.4).
        | `js.openpay.mx` es la única URL documentada (bibliotecas openpay.js y openpay-data.js). Los dominios
        | a los que esas bibliotecas se conectan o que incrustan (tokenización, antifraude) están NO VERIFICADOS:
        | se listan los de la API documentada y se amplían con CSP_OPENPAY_EXTRA tras validar en sandbox.
        */
        'openpay' => [
            'script' => ['https://js.openpay.mx'],
            'connect' => ['https://api.openpay.mx', 'https://sandbox-api.openpay.mx'],
            'frame' => [],
            'extra' => array_values(array_filter(explode(' ', (string) env('CSP_OPENPAY_EXTRA', '')))),
        ],

        /* Rutas cuyo documento carga Openpay.js. Una visita Inertia a ellas fuerza una carga completa. */
        'rutas_openpay' => ['tienda.pagos.show'],
    ],

    'hsts' => [
        /* Solo se envía en producción y por HTTPS. */
        'max_age' => (int) env('HSTS_MAX_AGE', 31536000),
        'incluir_subdominios' => (bool) env('HSTS_INCLUIR_SUBDOMINIOS', true),
    ],

    'limites' => [
        /* Solicitudes por minuto por IP. */
        'registro' => 5,
        'recuperacion_contrasena' => 5,
        'busqueda_publica' => 60,
        'exportaciones' => 10,
    ],
];
