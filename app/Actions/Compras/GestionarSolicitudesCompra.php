<?php

namespace App\Actions\Compras;

use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoSolicitudCompra;
use App\Models\ArticuloInventario;
use App\Models\CotizacionProveedor;
use App\Models\LineaSolicitudCompra;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Solicitudes internas de compra: borrador → enviada → aprobada/rechazada; aprobada → convertida.
 *
 * Convertir crea la orden de compra en borrador con `solicitud_compra_id` (la orden referencia la solicitud; no se
 * copian justificación ni solicitante). Los costos de la orden se proponen con el costo de referencia del
 * proveedor para cada artículo (cero si no hay) y se revisan en la orden antes de enviarla.
 *
 * @phpstan-type DatosSolicitud array{almacen_id: int, fecha_requerida?: string|null, justificacion?: string|null, lineas: list<array{articulo_inventario_id: int, cantidad: string|int|float, notas?: string|null}>}
 */
class GestionarSolicitudesCompra
{
    public function __construct(
        private readonly GeneradorFolios $folios,
        private readonly GestionarOrdenesCompra $ordenes,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  DatosSolicitud  $datos
     */
    public function crear(array $datos, User $actor): SolicitudCompra
    {
        return DB::transaction(function () use ($datos, $actor): SolicitudCompra {
            $solicitud = SolicitudCompra::query()->create([
                'folio' => $this->folios->siguiente('solicitud_compra'),
                'almacen_id' => $datos['almacen_id'],
                'estado' => EstadoSolicitudCompra::Borrador,
                'fecha_requerida' => $datos['fecha_requerida'] ?? null,
                'justificacion' => $datos['justificacion'] ?? null,
                'solicitada_por' => $actor->getKey(),
            ]);

            $this->reemplazarLineas($solicitud, $datos['lineas']);

            return $solicitud->refresh();
        });
    }

    /**
     * @param  DatosSolicitud  $datos
     */
    public function actualizar(SolicitudCompra $solicitud, array $datos): SolicitudCompra
    {
        return DB::transaction(function () use ($solicitud, $datos): SolicitudCompra {
            $solicitud = $this->bloquear($solicitud, [EstadoSolicitudCompra::Borrador], 'Solo se editan solicitudes en borrador.');

            $solicitud->fill([
                'almacen_id' => $datos['almacen_id'],
                'fecha_requerida' => $datos['fecha_requerida'] ?? null,
                'justificacion' => $datos['justificacion'] ?? null,
            ])->save();

            $this->reemplazarLineas($solicitud, $datos['lineas']);

            return $solicitud->refresh();
        });
    }

    public function enviar(SolicitudCompra $solicitud): SolicitudCompra
    {
        return DB::transaction(function () use ($solicitud): SolicitudCompra {
            $solicitud = $this->bloquear($solicitud, [EstadoSolicitudCompra::Borrador], 'Solo se envían solicitudes en borrador.');

            if (! $solicitud->lineas()->exists()) {
                throw ValidationException::withMessages(['lineas' => 'La solicitud no tiene líneas.']);
            }

            $solicitud->update(['estado' => EstadoSolicitudCompra::Enviada, 'enviada_en' => now()]);

            return $solicitud;
        });
    }

    public function aprobar(SolicitudCompra $solicitud, User $actor): SolicitudCompra
    {
        return DB::transaction(function () use ($solicitud, $actor): SolicitudCompra {
            $solicitud = $this->bloquear($solicitud, [EstadoSolicitudCompra::Enviada], 'Solo se aprueban solicitudes enviadas.');
            $solicitud->update([
                'estado' => EstadoSolicitudCompra::Aprobada,
                'revisada_por' => $actor->getKey(),
                'revisada_en' => now(),
            ]);

            return $solicitud;
        });
    }

    public function rechazar(SolicitudCompra $solicitud, User $actor, string $motivo): SolicitudCompra
    {
        return DB::transaction(function () use ($solicitud, $actor, $motivo): SolicitudCompra {
            $solicitud = $this->bloquear($solicitud, [EstadoSolicitudCompra::Enviada], 'Solo se rechazan solicitudes enviadas.');
            $solicitud->update([
                'estado' => EstadoSolicitudCompra::Rechazada,
                'motivo_rechazo' => $motivo,
                'revisada_por' => $actor->getKey(),
                'revisada_en' => now(),
            ]);

            return $solicitud;
        });
    }

    /**
     * Crea la orden de compra (borrador) a partir de la solicitud aprobada.
     */
    public function convertir(SolicitudCompra $solicitud, Proveedor $proveedor, string $fechaEmision, User $actor): OrdenCompra
    {
        return DB::transaction(function () use ($solicitud, $proveedor, $fechaEmision, $actor): OrdenCompra {
            $solicitud = $this->bloquear($solicitud, [EstadoSolicitudCompra::Aprobada], 'Solo se convierten solicitudes aprobadas que aún no tienen orden.');

            if (! $proveedor->activo) {
                throw ValidationException::withMessages(['proveedor_id' => 'El proveedor está inactivo.']);
            }

            $seleccionada = CotizacionProveedor::query()
                ->where('solicitud_compra_id', $solicitud->id)
                ->where('estado', EstadoCotizacionProveedor::Seleccionada)
                ->value('folio');

            if (is_string($seleccionada)) {
                throw ValidationException::withMessages(['estado' => "La solicitud tiene la cotización ganadora {$seleccionada}: genera la orden desde esa cotización."]);
            }

            $lineas = $solicitud->lineas()->orderBy('id')->get();
            $costosReferencia = DB::table('articulo_proveedor')
                ->where('proveedor_id', $proveedor->id)
                ->whereIn('articulo_inventario_id', $lineas->pluck('articulo_inventario_id'))
                ->pluck('costo_referencia', 'articulo_inventario_id');

            $orden = $this->ordenes->crear([
                'proveedor_id' => $proveedor->id,
                'almacen_id' => $solicitud->almacen_id,
                'solicitud_compra_id' => $solicitud->id,
                'fecha_emision' => $fechaEmision,
                'fecha_esperada' => $solicitud->fecha_requerida?->toDateString(),
                'lineas' => array_values($lineas->map(fn (LineaSolicitudCompra $linea): array => [
                    'articulo_inventario_id' => $linea->articulo_inventario_id,
                    'descripcion' => $linea->descripcion,
                    'cantidad' => $linea->cantidad,
                    'costo_unitario' => is_numeric($costosReferencia->get($linea->articulo_inventario_id))
                        ? (string) $costosReferencia->get($linea->articulo_inventario_id)
                        : '0',
                ])->all()),
            ], $actor);

            $this->marcarConvertida($solicitud, $orden);

            return $orden;
        });
    }

    /**
     * Marca la solicitud como convertida en la orden indicada (también al generar la orden desde una cotización).
     */
    public function marcarConvertida(SolicitudCompra $solicitud, OrdenCompra $orden): void
    {
        $solicitud->update(['estado' => EstadoSolicitudCompra::Convertida]);

        $this->auditoria->registrar(
            accion: 'convertir',
            modulo: 'compras',
            entidad: $solicitud,
            descripcion: "Solicitud {$solicitud->folio} convertida en la orden {$orden->folio}",
            contexto: ['orden_compra_id' => $orden->id],
        );
    }

    /**
     * Bloquea la solicitud y verifica su estado. Pública para que la generación desde cotización comparta la regla.
     *
     * @param  list<EstadoSolicitudCompra>  $permitidos
     */
    public function bloquear(SolicitudCompra $solicitud, array $permitidos, string $mensaje): SolicitudCompra
    {
        /** @var SolicitudCompra $bloqueada */
        $bloqueada = SolicitudCompra::query()->whereKey($solicitud->getKey())->lockForUpdate()->firstOrFail();

        if (! in_array($bloqueada->estado, $permitidos, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }

        return $bloqueada;
    }

    /**
     * @param  list<array{articulo_inventario_id: int, cantidad: string|int|float, notas?: string|null}>  $lineas
     */
    private function reemplazarLineas(SolicitudCompra $solicitud, array $lineas): void
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos un artículo.']);
        }

        $solicitud->lineas()->delete();

        foreach ($lineas as $indice => $linea) {
            $articulo = ArticuloInventario::query()->with(['material', 'variante.producto'])->findOrFail($linea['articulo_inventario_id']);

            if (! $articulo->activo) {
                throw ValidationException::withMessages(["lineas.{$indice}.articulo_inventario_id" => 'El artículo está inactivo.']);
            }

            $cantidad = Decimal::normalizar((string) $linea['cantidad']);

            if (! Decimal::esPositivo($cantidad)) {
                throw ValidationException::withMessages(["lineas.{$indice}.cantidad" => 'La cantidad debe ser mayor que cero.']);
            }

            LineaSolicitudCompra::query()->create([
                'solicitud_compra_id' => $solicitud->id,
                'articulo_inventario_id' => $articulo->id,
                'descripcion' => mb_substr($articulo->nombreVisible(), 0, 200),
                'cantidad' => $cantidad,
                'notas' => $linea['notas'] ?? null,
            ]);
        }
    }
}
