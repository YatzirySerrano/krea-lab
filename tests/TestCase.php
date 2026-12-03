<?php

namespace Tests;

use Database\Seeders\PermisosYRolesSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Las pruebas con base de datos parten de la configuración esencial (permisos y roles).
     */
    protected bool $seed = true;

    protected string $seeder = PermisosYRolesSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas de servidor no dependen de la compilación de Vite.
        $this->withoutVite();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
