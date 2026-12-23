<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Ejecuta únicamente la configuración esencial. No crea usuarios ni datos comerciales.
 *
 * El primer superadministrador se crea con `php artisan krea:crear-superadministrador`.
 * Los datos de demostración, cuando existan, se cargarán solo de forma explícita en entornos locales.
 * En `local` además se publica el contenido inicial del sitio (`ContenidoInicialSeeder`), sin sobrescribir nada editado.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermisosYRolesSeeder::class,
            CatalogosTecnicosSeeder::class,
            ComercialSeeder::class,
            FinanzasSeeder::class,
            PuntoVentaSeeder::class,
            MaquinariaSeeder::class,
            ProduccionSeeder::class,
            PersonalSeeder::class,
            ContenidoSeeder::class,
            PosventaSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(ContenidoInicialSeeder::class);
        }
    }
}
