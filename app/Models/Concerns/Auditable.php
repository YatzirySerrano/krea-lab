<?php

namespace App\Models\Concerns;

use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra en auditoría la creación, modificación y eliminación del modelo.
 *
 * El modelo debe definir `protected string $moduloAuditoria`. Los atributos ocultos
 * y los devueltos por `camposExcluidosDeAuditoria()` nunca se registran.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $modelo): void {
            /** @var Model&self $modelo */
            $modelo->registrarAuditoria('crear', [], $modelo->atributosAuditables($modelo->getAttributes()));
        });

        static::updated(function (Model $modelo): void {
            /** @var Model&self $modelo */
            $cambios = $modelo->atributosAuditables($modelo->getChanges());

            if ($cambios === []) {
                return;
            }

            $anteriores = array_intersect_key($modelo->getPrevious(), $cambios);
            $modelo->registrarAuditoria('editar', $modelo->atributosAuditables($anteriores), $cambios);
        });

        static::deleted(function (Model $modelo): void {
            /** @var Model&self $modelo */
            $modelo->registrarAuditoria('eliminar', $modelo->atributosAuditables($modelo->getAttributes()), []);
        });
    }

    /**
     * @param  array<string, mixed>  $anteriores
     * @param  array<string, mixed>  $nuevos
     */
    protected function registrarAuditoria(string $accion, array $anteriores, array $nuevos): void
    {
        app(RegistradorAuditoria::class)->registrar(
            accion: $accion,
            modulo: $this->moduloAuditoria,
            entidad: $this,
            valoresAnteriores: $anteriores,
            valoresNuevos: $nuevos,
            descripcion: class_basename($this).' #'.$this->getKey(),
        );
    }

    /**
     * Atributos adicionales que no se registran (sobrescribir en el modelo cuando aplique).
     *
     * @return list<string>
     */
    protected function camposExcluidosDeAuditoria(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>
     */
    protected function atributosAuditables(array $atributos): array
    {
        $excluir = [
            ...$this->getHidden(),
            ...$this->camposExcluidosDeAuditoria(),
            'created_at',
            'updated_at',
        ];

        return array_diff_key($atributos, array_flip($excluir));
    }
}
