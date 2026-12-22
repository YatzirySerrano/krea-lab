<?php

namespace App\Actions\Produccion;

use App\Enums\EstadoVersionReceta;
use App\Models\ArticuloInventario;
use App\Models\ComponenteReceta;
use App\Models\Maquina;
use App\Models\OperacionReceta;
use App\Models\Receta;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\VersionReceta;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Costeo\ConvertidorUnidades;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Versionado de recetas (PRODUCTION.md §2). Solo un borrador nunca usado se edita; cambiar una receta
 * activa = crear versión nueva (copia editable), activarla (retira la anterior). Los históricos no cambian.
 */
class GestionarVersionesReceta
{
    public function __construct(
        private readonly ConvertidorUnidades $convertidor,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    public function crearVersion(Receta $receta, ?VersionReceta $base, User $usuario): VersionReceta
    {
        if ($base !== null && $base->receta_id !== $receta->id) {
            throw ValidationException::withMessages(['base' => 'La versión base no pertenece a esta receta.']);
        }

        return DB::transaction(function () use ($receta, $base, $usuario): VersionReceta {
            Receta::query()->lockForUpdate()->findOrFail($receta->id);
            $numero = (int) VersionReceta::query()->where('receta_id', $receta->id)->max('numero') + 1;

            $version = VersionReceta::query()->create([
                'receta_id' => $receta->id,
                'numero' => $numero,
                'notas' => $base !== null ? "Copia de la versión {$base->numero}." : null,
                'creado_por' => $usuario->id,
            ]);

            if ($base !== null) {
                foreach ($base->componentes as $componente) {
                    $version->componentes()->create($componente->only(['tipo', 'articulo_inventario_id', 'cantidad', 'unidad_medida_id', 'merma_porcentaje', 'notas', 'orden']));
                }

                foreach ($base->operaciones as $operacion) {
                    $version->operaciones()->create($operacion->only([
                        'secuencia', 'nombre', 'tipo_maquina_id', 'maquina_id', 'minutos_maquina',
                        'unidades_por_lote', 'minutos_preparacion', 'minutos_mano_obra', 'notas',
                    ]));
                }
            }

            return $version;
        });
    }

    public function activar(VersionReceta $version, User $usuario): VersionReceta
    {
        return DB::transaction(function () use ($version, $usuario): VersionReceta {
            Receta::query()->lockForUpdate()->findOrFail($version->receta_id);
            /** @var VersionReceta $bloqueada */
            $bloqueada = VersionReceta::query()->lockForUpdate()->findOrFail($version->id);

            if ($bloqueada->estado !== EstadoVersionReceta::Borrador) {
                throw ValidationException::withMessages(['estado' => 'Solo se activa una versión en borrador.']);
            }

            if (! $bloqueada->componentes()->exists() && ! $bloqueada->operaciones()->exists()) {
                throw ValidationException::withMessages(['estado' => 'Agrega al menos un componente u operación antes de activar.']);
            }

            $anterior = VersionReceta::query()
                ->where('receta_id', $bloqueada->receta_id)
                ->where('estado', EstadoVersionReceta::Activa->value)
                ->lockForUpdate()
                ->first();

            $anterior?->forceFill(['estado' => EstadoVersionReceta::Retirada, 'retirada_en' => now()])->save();

            $bloqueada->forceFill([
                'estado' => EstadoVersionReceta::Activa,
                'vigente_desde' => now(),
                'activada_por' => $usuario->id,
            ])->save();

            $this->auditoria->registrar(
                accion: 'activar_version',
                modulo: 'produccion',
                entidad: $bloqueada,
                valoresAnteriores: ['version_activa' => $anterior?->numero],
                valoresNuevos: ['version_activa' => $bloqueada->numero],
                descripcion: "Receta #{$bloqueada->receta_id}: versión {$bloqueada->numero} activada",
                usuario: $usuario,
            );

            $version->setRawAttributes($bloqueada->getAttributes(), true);

            return $version;
        });
    }

    public function retirar(VersionReceta $version, User $usuario): VersionReceta
    {
        if ($version->estado !== EstadoVersionReceta::Activa) {
            throw ValidationException::withMessages(['estado' => 'Solo se retira la versión activa.']);
        }

        $version->forceFill(['estado' => EstadoVersionReceta::Retirada, 'retirada_en' => now()])->save();

        return $version;
    }

    public function eliminarBorrador(VersionReceta $version): void
    {
        $this->asegurarEditable($version);
        $version->delete();
    }

    /**
     * @param  array{tipo: string, articulo_inventario_id: int, cantidad: string, unidad_medida_id: int, merma_porcentaje?: string|null, notas?: string|null, orden?: int|null}  $datos
     */
    public function guardarComponente(VersionReceta $version, array $datos, ?ComponenteReceta $componente = null): ComponenteReceta
    {
        $this->asegurarEditable($version);

        $articulo = ArticuloInventario::query()->with('unidadMedida')->findOrFail($datos['articulo_inventario_id']);
        $unidad = UnidadMedida::query()->findOrFail($datos['unidad_medida_id']);

        if (! $this->convertidor->sonCompatibles($unidad, $articulo->unidadMedida)) {
            throw ValidationException::withMessages(['unidad_medida_id' => "La unidad {$unidad->clave} no se puede convertir a la unidad del artículo ({$articulo->unidadMedida->clave})."]);
        }

        $datos['orden'] ??= $componente->orden ?? ((int) $version->componentes()->max('orden') + 1);

        if ($componente === null) {
            return $version->componentes()->create($datos);
        }

        $componente->update($datos);

        return $componente;
    }

    public function eliminarComponente(VersionReceta $version, ComponenteReceta $componente): void
    {
        $this->asegurarEditable($version);
        $componente->delete();
    }

    /**
     * @param  array{secuencia: int, nombre: string, tipo_maquina_id?: int|null, maquina_id?: int|null, minutos_maquina: string, unidades_por_lote: string, minutos_preparacion: string, minutos_mano_obra: string, notas?: string|null}  $datos
     */
    public function guardarOperacion(VersionReceta $version, array $datos, ?OperacionReceta $operacion = null): OperacionReceta
    {
        $this->asegurarEditable($version);

        if (isset($datos['maquina_id'])) {
            $maquina = Maquina::query()->findOrFail($datos['maquina_id']);
            $datos['tipo_maquina_id'] ??= $maquina->tipo_maquina_id;

            if ($maquina->tipo_maquina_id !== (int) $datos['tipo_maquina_id']) {
                throw ValidationException::withMessages(['maquina_id' => 'La máquina no es del tipo indicado.']);
            }
        }

        if (($datos['tipo_maquina_id'] ?? null) === null && Decimal::esPositivo($datos['minutos_maquina'])) {
            throw ValidationException::withMessages(['tipo_maquina_id' => 'Indica el tipo de máquina para registrar minutos de máquina.']);
        }

        if ($operacion === null) {
            return $version->operaciones()->create($datos);
        }

        $operacion->update($datos);

        return $operacion;
    }

    public function eliminarOperacion(VersionReceta $version, OperacionReceta $operacion): void
    {
        $this->asegurarEditable($version);
        $operacion->delete();
    }

    public function asegurarEditable(VersionReceta $version): void
    {
        if (! $version->esEditable()) {
            throw ValidationException::withMessages(['version' => 'Esta versión es inmutable (activa, retirada o usada en producción). Crea una versión nueva.']);
        }
    }
}
