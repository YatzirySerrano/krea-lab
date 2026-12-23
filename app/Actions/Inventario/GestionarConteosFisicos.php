<?php

namespace App\Actions\Inventario;

use App\Enums\EstadoConteoFisico;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\ConteoFisico;
use App\Models\Existencia;
use App\Models\LineaConteoFisico;
use App\Models\LoteInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Conteos físicos con hoja de conteo.
 *
 * - Iniciar congela la existencia teórica de cada fila de existencias (artículo + ubicación + lote) del almacén
 *   o de la ubicación contada. Durante el conteo pueden agregarse filas encontradas que no estaban en la hoja.
 * - Cerrar exige todas las líneas contadas y genera, por cada diferencia, un ajuste positivo o negativo con
 *   `ServicioInventario` y la clave de idempotencia `conteo_fisico:{conteo}:linea:{linea}`. La diferencia se
 *   calcula contra la existencia congelada.
 * - Decisión (bloqueo en lugar de recálculo): mientras el conteo está en curso, `ServicioInventario` rechaza todo
 *   movimiento (entradas y salidas: venta, mostrador, transferencia, producción, compra…) sobre las filas de la hoja
 *   (artículo + ubicación + lote) con un mensaje que nombra el conteo; la asignación automática de salidas las omite.
 *   Solo pasan los ajustes del propio cierre (origen `LineaConteoFisico`). Recalcular contra «existencia actual +
 *   movimientos desde el congelado» no resuelve el problema, porque no se sabe si lo contado ya reflejaba la venta;
 *   con el bloqueo, existencia congelada = existencia al cerrar y el ajuste nunca duplica una venta. Las filas que no
 *   están en la hoja (otras ubicaciones de un conteo parcial) siguen operando; una fila agregada durante el conteo
 *   queda bloqueada desde que se agrega. Cerrar o cancelar el conteo libera las filas.
 */
class GestionarConteosFisicos
{
    public function __construct(
        private readonly GeneradorFolios $folios,
        private readonly ServicioInventario $inventario,
        private readonly GestionarLotes $lotes,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  array{almacen_id: int, ubicacion_almacen_id?: int|null, notas?: string|null}  $datos
     */
    public function crear(array $datos, User $actor): ConteoFisico
    {
        $almacen = Almacen::query()->findOrFail($datos['almacen_id']);
        $ubicacionId = $datos['ubicacion_almacen_id'] ?? null;

        if ($ubicacionId !== null) {
            $this->ubicacionDelAlmacen($almacen, $ubicacionId);
        }

        return DB::transaction(fn (): ConteoFisico => ConteoFisico::query()->create([
            'folio' => $this->folios->siguiente('conteo_fisico'),
            'almacen_id' => $almacen->id,
            'ubicacion_almacen_id' => $ubicacionId,
            'estado' => EstadoConteoFisico::Borrador,
            'notas' => $datos['notas'] ?? null,
            'creado_por' => $actor->getKey(),
        ]));
    }

    /**
     * Congela la existencia teórica (filas con cantidad distinta de cero de artículos vigentes) y abre la captura.
     */
    public function iniciar(ConteoFisico $conteo, User $actor): ConteoFisico
    {
        return DB::transaction(function () use ($conteo, $actor): ConteoFisico {
            $conteo = $this->bloquear($conteo, [EstadoConteoFisico::Borrador], 'Solo se inicia un conteo en borrador.');

            $abierto = ConteoFisico::query()
                ->whereKeyNot($conteo->id)
                ->where('almacen_id', $conteo->almacen_id)
                ->where('estado', EstadoConteoFisico::EnConteo)
                ->when($conteo->ubicacion_almacen_id, fn (Builder $q, int $ubicacion) => $q->where(
                    fn (Builder $q) => $q->whereNull('ubicacion_almacen_id')->orWhere('ubicacion_almacen_id', $ubicacion),
                ))
                ->value('folio');

            if (is_string($abierto)) {
                throw ValidationException::withMessages(['estado' => "El conteo {$abierto} ya está abierto para este almacén o ubicación; ciérralo o cancélalo primero."]);
            }

            $filas = Existencia::query()
                ->where('almacen_id', $conteo->almacen_id)
                ->when($conteo->ubicacion_almacen_id, fn (Builder $q, int $ubicacion) => $q->where('ubicacion_almacen_id', $ubicacion))
                ->where('cantidad', '!=', 0)
                ->whereHas('articulo', fn (Builder $q) => $q->vigentes())
                ->orderBy('articulo_inventario_id')
                ->orderBy('clave_ubicacion')
                ->orderBy('clave_lote')
                ->get();

            foreach ($filas as $fila) {
                LineaConteoFisico::query()->create([
                    'conteo_fisico_id' => $conteo->id,
                    'articulo_inventario_id' => $fila->articulo_inventario_id,
                    'ubicacion_almacen_id' => $fila->ubicacion_almacen_id,
                    'lote_inventario_id' => $fila->lote_inventario_id,
                    'cantidad_teorica' => Decimal::normalizar($fila->cantidad),
                ]);
            }

            $conteo->update([
                'estado' => EstadoConteoFisico::EnConteo,
                'iniciado_por' => $actor->getKey(),
                'iniciado_en' => now(),
            ]);

            return $conteo;
        });
    }

    /**
     * Agrega a la hoja una fila encontrada durante el conteo (artículo, ubicación y lote que no estaban).
     * Su existencia teórica es la vigente en ese momento (normalmente cero).
     */
    public function agregarLinea(ConteoFisico $conteo, ArticuloInventario $articulo, ?int $ubicacionId, ?string $codigoLote, User $actor): LineaConteoFisico
    {
        return DB::transaction(function () use ($conteo, $articulo, $ubicacionId, $codigoLote): LineaConteoFisico {
            $conteo = $this->bloquear($conteo, [EstadoConteoFisico::EnConteo], 'Solo se agregan líneas a un conteo en curso.');
            $ubicacionId ??= $conteo->ubicacion_almacen_id;

            if ($conteo->ubicacion_almacen_id !== null && $ubicacionId !== $conteo->ubicacion_almacen_id) {
                throw ValidationException::withMessages(['ubicacion_almacen_id' => 'Este conteo es de una sola ubicación.']);
            }

            if ($ubicacionId !== null) {
                $this->ubicacionDelAlmacen($conteo->almacen()->firstOrFail(), $ubicacionId);
            }

            if (! $articulo->activo) {
                throw ValidationException::withMessages(['articulo_inventario_id' => 'El artículo está inactivo.']);
            }

            $lote = $this->loteParaLinea($articulo, $codigoLote);

            $duplicada = $conteo->lineas()
                ->where('articulo_inventario_id', $articulo->id)
                ->where('clave_ubicacion', $ubicacionId ?? 0)
                ->where('clave_lote', $lote->id ?? 0)
                ->exists();

            if ($duplicada) {
                throw ValidationException::withMessages(['articulo_inventario_id' => 'Esa combinación de artículo, ubicación y lote ya está en la hoja.']);
            }

            $teorica = Existencia::query()
                ->where('almacen_id', $conteo->almacen_id)
                ->where('articulo_inventario_id', $articulo->id)
                ->where('clave_ubicacion', $ubicacionId ?? 0)
                ->where('clave_lote', $lote->id ?? 0)
                ->value('cantidad');

            return LineaConteoFisico::query()->create([
                'conteo_fisico_id' => $conteo->id,
                'articulo_inventario_id' => $articulo->id,
                'ubicacion_almacen_id' => $ubicacionId,
                'lote_inventario_id' => $lote?->id,
                'cantidad_teorica' => Decimal::normalizar(is_numeric($teorica) ? (string) $teorica : '0'),
            ]);
        });
    }

    /**
     * Guarda cantidades contadas. Una cantidad vacía deja la línea sin contar.
     *
     * @param  list<array{id: int, cantidad_contada: string|null, notas?: string|null}>  $capturas
     */
    public function capturar(ConteoFisico $conteo, array $capturas, User $actor): void
    {
        DB::transaction(function () use ($conteo, $capturas, $actor): void {
            $conteo = $this->bloquear($conteo, [EstadoConteoFisico::EnConteo], 'Solo se capturan cantidades de un conteo en curso.');
            $lineas = $conteo->lineas()->get()->keyBy('id');

            foreach ($capturas as $indice => $captura) {
                /** @var LineaConteoFisico|null $linea */
                $linea = $lineas->get($captura['id']);

                if ($linea === null) {
                    throw ValidationException::withMessages(["lineas.{$indice}.id" => 'La línea no pertenece al conteo.']);
                }

                $contada = $captura['cantidad_contada'];
                $contada = $contada === null || $contada === '' ? null : Decimal::normalizar($contada);

                $linea->fill([
                    'cantidad_contada' => $contada,
                    'diferencia' => $contada === null ? null : Decimal::restar($contada, Decimal::normalizar($linea->cantidad_teorica)),
                    'notas' => $captura['notas'] ?? $linea->notas,
                    'contada_por' => $contada === null ? null : $actor->getKey(),
                ]);

                if ($linea->isDirty()) {
                    $linea->save();
                }
            }
        });
    }

    public function cancelar(ConteoFisico $conteo, string $motivo): ConteoFisico
    {
        return DB::transaction(function () use ($conteo, $motivo): ConteoFisico {
            $conteo = $this->bloquear($conteo, [EstadoConteoFisico::Borrador, EstadoConteoFisico::EnConteo], 'Solo se cancela un conteo en borrador o en curso.');
            $conteo->update(['estado' => EstadoConteoFisico::Cancelado, 'motivo_cancelacion' => $motivo]);

            return $conteo;
        });
    }

    /**
     * Cierra el conteo y genera un ajuste por cada línea con diferencia, en una sola transacción.
     *
     * @return int Número de ajustes generados.
     */
    public function cerrar(ConteoFisico $conteo, User $actor): int
    {
        return DB::transaction(function () use ($conteo, $actor): int {
            $conteo = $this->bloquear($conteo, [EstadoConteoFisico::EnConteo], 'Solo se cierra un conteo en curso.');
            $lineas = $conteo->lineas()->with(['articulo', 'ubicacion', 'lote'])->orderBy('id')->get();

            if ($lineas->isEmpty()) {
                throw ValidationException::withMessages(['lineas' => 'La hoja de conteo no tiene líneas.']);
            }

            $pendientes = $lineas->whereNull('cantidad_contada')->count();

            if ($pendientes > 0) {
                throw ValidationException::withMessages(['lineas' => "Faltan {$pendientes} líneas por contar. Captura todas las cantidades (cero si no hay piezas) antes de cerrar."]);
            }

            /** @var Almacen $almacen */
            $almacen = $conteo->almacen()->firstOrFail();
            $ajustes = 0;

            foreach ($lineas as $linea) {
                $diferencia = Decimal::normalizar((string) $linea->diferencia);
                $signo = Decimal::comparar($diferencia, '0');

                if ($signo === 0) {
                    continue;
                }

                /** @var ArticuloInventario $articulo */
                $articulo = $linea->articulo;

                $movimiento = $this->inventario->registrar(
                    articulo: $articulo,
                    almacen: $almacen,
                    tipo: $signo > 0 ? TipoMovimientoInventario::AjustePositivo : TipoMovimientoInventario::AjusteNegativo,
                    cantidad: $signo > 0 ? $diferencia : Decimal::negar($diferencia),
                    origen: $linea,
                    motivo: "Conteo físico {$conteo->folio}",
                    claveIdempotencia: "conteo_fisico:{$conteo->id}:linea:{$linea->id}",
                    usuario: $actor,
                    ubicacion: $linea->ubicacion,
                    lote: $linea->lote,
                );

                $linea->forceFill(['movimiento_inventario_id' => $movimiento->id])->save();
                $ajustes++;
            }

            $conteo->update([
                'estado' => EstadoConteoFisico::Cerrado,
                'cerrado_por' => $actor->getKey(),
                'cerrado_en' => now(),
            ]);

            $this->auditoria->registrar(
                accion: 'cerrar',
                modulo: 'inventario',
                entidad: $conteo,
                descripcion: "Conteo físico {$conteo->folio} cerrado con {$ajustes} ajustes",
                contexto: ['lineas' => $lineas->count(), 'ajustes' => $ajustes],
                usuario: $actor,
            );

            return $ajustes;
        });
    }

    /**
     * @param  list<EstadoConteoFisico>  $permitidos
     */
    private function bloquear(ConteoFisico $conteo, array $permitidos, string $mensaje): ConteoFisico
    {
        /** @var ConteoFisico $bloqueado */
        $bloqueado = ConteoFisico::query()->whereKey($conteo->getKey())->lockForUpdate()->firstOrFail();

        if (! in_array($bloqueado->estado, $permitidos, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }

        return $bloqueado;
    }

    private function ubicacionDelAlmacen(Almacen $almacen, int $ubicacionId): UbicacionAlmacen
    {
        $ubicacion = UbicacionAlmacen::query()->whereKey($ubicacionId)->where('almacen_id', $almacen->id)->first();

        if ($ubicacion === null) {
            throw ValidationException::withMessages(['ubicacion_almacen_id' => "La ubicación no pertenece a {$almacen->nombre}."]);
        }

        return $ubicacion;
    }

    /**
     * Un lote encontrado en el conteo puede no estar registrado: se registra (su existencia teórica será cero).
     */
    private function loteParaLinea(ArticuloInventario $articulo, ?string $codigoLote): ?LoteInventario
    {
        return $this->lotes->resolver($articulo, $codigoLote, esEntrada: true);
    }
}
