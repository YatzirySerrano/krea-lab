<?php

namespace App\Actions\PuntoVenta;

use App\Enums\AlcancePromocion;
use App\Enums\TipoDescuentoPromocion;
use App\Models\Cupon;
use App\Models\Promocion;
use App\Models\ReglaPromocion;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de promociones (con sus objetivos) y cupones. Las promociones no se eliminan: se desactivan.
 * Cambios de datos auditados con `Auditable`; los objetivos, con un registro explícito.
 */
class GestionarPromociones
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * @param  array<string, mixed>  $datos  Columnas de `promociones` ya validadas.
     * @param  list<int>  $objetivoIds
     *
     * @throws ValidationException
     */
    public function guardar(array $datos, array $objetivoIds, User $usuario, ?Promocion $promocion = null): Promocion
    {
        $alcance = $datos['alcance'] instanceof AlcancePromocion ? $datos['alcance'] : AlcancePromocion::from((string) $datos['alcance']);
        $tipo = $datos['tipo_descuento'] instanceof TipoDescuentoPromocion ? $datos['tipo_descuento'] : TipoDescuentoPromocion::from((string) $datos['tipo_descuento']);

        if ($alcance !== AlcancePromocion::Pedido && $objetivoIds === []) {
            throw ValidationException::withMessages(['objetivos' => 'Elige al menos un objetivo para este alcance.']);
        }

        if (! $datos['canal_tienda_en_linea'] && ! $datos['canal_punto_venta']) {
            throw ValidationException::withMessages(['canales' => 'Elige al menos un canal.']);
        }

        $datos['porcentaje'] = $tipo === TipoDescuentoPromocion::Porcentaje ? $datos['porcentaje'] : null;
        $datos['monto_centavos'] = $tipo === TipoDescuentoPromocion::MontoFijo ? $datos['monto_centavos'] : null;

        return DB::transaction(function () use ($datos, $objetivoIds, $usuario, $promocion, $alcance): Promocion {
            $promocion ??= new Promocion;
            $nueva = ! $promocion->exists;
            $promocion->fill($datos);

            if ($nueva) {
                $promocion->forceFill(['creado_por' => $usuario->id]);
            }

            $promocion->save();

            $tipoObjetivo = $alcance->tipoObjetivo();
            $anteriores = $promocion->reglas()->orderBy('id')->get(['tipo_objetivo', 'objetivo_id'])
                ->map(fn (ReglaPromocion $r): string => "{$r->tipo_objetivo->value}:{$r->objetivo_id}")->all();
            $promocion->reglas()->delete();

            if ($tipoObjetivo !== null) {
                foreach (array_values(array_unique($objetivoIds)) as $id) {
                    $promocion->reglas()->create(['tipo_objetivo' => $tipoObjetivo, 'objetivo_id' => $id]);
                }
            }

            $nuevas = $tipoObjetivo === null ? [] : array_map(fn (int $id): string => "{$tipoObjetivo->value}:{$id}", array_values(array_unique($objetivoIds)));

            if ($anteriores !== $nuevas) {
                $this->auditoria->registrar(
                    accion: 'objetivos_promocion',
                    modulo: 'punto_venta',
                    entidad: $promocion,
                    valoresAnteriores: ['objetivos' => $anteriores],
                    valoresNuevos: ['objetivos' => $nuevas],
                    descripcion: "Objetivos de la promoción {$promocion->nombre}",
                    usuario: $usuario,
                );
            }

            return $promocion;
        });
    }

    /**
     * @throws ValidationException
     */
    public function crearCupon(Promocion $promocion, string $codigo, ?int $limiteUsos, ?int $limitePorCliente, User $usuario): Cupon
    {
        if (! $promocion->requiere_cupon) {
            throw ValidationException::withMessages(['codigo' => 'La promoción no es de cupón: márcala como «requiere cupón» primero.']);
        }

        $cupon = new Cupon([
            'promocion_id' => $promocion->id,
            'codigo' => Cupon::normalizarCodigo($codigo),
            'limite_usos' => $limiteUsos,
            'limite_usos_por_cliente' => $limitePorCliente,
            'activo' => true,
        ]);
        $cupon->forceFill(['creado_por' => $usuario->id])->save();

        return $cupon;
    }

    public function cambiarEstadoCupon(Cupon $cupon, bool $activo): Cupon
    {
        $cupon->forceFill(['activo' => $activo])->save();

        return $cupon;
    }
}
