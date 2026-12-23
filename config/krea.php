<?php

/*
| Parámetros de infraestructura de KREA LAB. Los valores comerciales NO van aquí:
| se administran desde el ERP (tabla `configuraciones` y entidades dedicadas).
*/

return [

    'zona_horaria_comercial' => env('KREA_ZONA_HORARIA_COMERCIAL', 'America/Mexico_City'),

    'moneda' => 'MXN',

    'seguridad' => [
        // La autenticación de dos factores es obligatoria para acceder al ERP.
        'exigir_2fa_erp' => (bool) env('KREA_EXIGIR_2FA_ERP', true),
    ],

    // Fotografías versionadas que importa `krea:publicar-contenido-inicial` (manifiesto `medios.json`).
    'medios_iniciales' => database_path('seeders/medios'),

];
