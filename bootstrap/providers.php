<?php

use App\Providers\AppServiceProvider;
use App\Providers\ComercialFinanzasServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PagosServiceProvider;
use App\Providers\SeguridadServiceProvider;

return [
    AppServiceProvider::class,
    ComercialFinanzasServiceProvider::class,
    FortifyServiceProvider::class,
    PagosServiceProvider::class,
    SeguridadServiceProvider::class,
];
