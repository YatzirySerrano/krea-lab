<?php

use App\Providers\AppServiceProvider;
use App\Providers\ComercialFinanzasServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PagosServiceProvider;

return [
    AppServiceProvider::class,
    ComercialFinanzasServiceProvider::class,
    FortifyServiceProvider::class,
    PagosServiceProvider::class,
];
