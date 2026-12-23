<?php

namespace App\Console\Commands;

use App\Actions\Contenido\PublicarContenidoInicial as AccionPublicarContenidoInicial;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('krea:publicar-contenido-inicial {--dry-run : Muestra lo que haría sin modificar nada}')]
#[Description('Publica el contenido inicial del sitio sin sobrescribir páginas editadas o publicadas por el propietario')]
class PublicarContenidoInicial extends Command
{
    public function handle(AccionPublicarContenidoInicial $accion): int
    {
        $simular = (bool) $this->option('dry-run');
        $acciones = $accion->ejecutar($simular);

        if ($simular) {
            $this->components->warn('Simulación: no se modificó nada.');
        }

        $this->table(['Elemento', 'Acción', 'Detalle'], array_map(fn (array $fila): array => array_values($fila), $acciones));

        $publicadas = count(array_filter($acciones, fn (array $fila): bool => in_array($fila['accion'], ['publicada', 'publicaria'], true)));
        $this->components->info(($simular ? 'Se publicarían' : 'Publicados').": {$publicadas} elementos.");

        return self::SUCCESS;
    }
}
