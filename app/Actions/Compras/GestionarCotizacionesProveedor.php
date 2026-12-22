<?php

namespace App\Actions\Compras;

use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoSolicitudCompra;
use App\Models\ArticuloInventario;
use App\Models\CotizacionProveedor;
use App\Models\Impuesto;
use App\Models\LineaCotizacionProveedor;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cotizaciones de proveedor: registro (con archivo opcional en el disco privado `local`), comparación,
 * selección de la ganadora y generación de la orden de compra con sus precios ofertados.
 *
 * Importes en el servidor con la misma fórmula que la orden: subtotal = redondeo(cantidad × costo_unitario),
 * impuesto = redondeo(subtotal × tasa). Al seleccionar una cotización de una solicitud, las demás cotizaciones
 * de esa solicitud quedan descartadas. Solo se selecciona una cotización vigente.
 *
 * @phpstan-type LineaCotizacion array{articulo_inventario_id: int, linea_solicitud_compra_id?: int|null, cantidad: string|int|float, costo_unitario: string, impuesto_id?: int|null}
 * @phpstan-type DatosCotizacion array{proveedor_id: int, solicitud_compra_id?: int|null, referencia_proveedor?: string|null, fecha_cotizacion: string, vigente_hasta?: string|null, dias_entrega?: int|null, condiciones?: string|null, lineas: list<LineaCotizacion>}
 */
class GestionarCotizacionesProveedor
{
    public const string DISCO = 'local';

    public function __construct(
        private readonly GeneradorFolios $folios,
        private readonly GestionarOrdenesCompra $ordenes,
        private readonly GestionarSolicitudesCompra $solicitudes,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  DatosCotizacion  $datos
     */
    public function registrar(array $datos, ?UploadedFile $archivo, User $actor): CotizacionProveedor
    {
        $rutaGuardada = null;

        try {
            return DB::transaction(function () use ($datos, $archivo, $actor, &$rutaGuardada): CotizacionProveedor {
                $this->validarSolicitud($datos['solicitud_compra_id'] ?? null);

                $cotizacion = CotizacionProveedor::query()->create([
                    'folio' => $this->folios->siguiente('cotizacion_proveedor'),
                    'estado' => EstadoCotizacionProveedor::Recibida,
                    'registrada_por' => $actor->getKey(),
                    ...$this->datosEncabezado($datos),
                ]);

                $this->reemplazarLineas($cotizacion, $datos['lineas']);

                if ($archivo !== null) {
                    $rutaGuardada = $this->guardarArchivo($cotizacion, $archivo);
                }

                return $cotizacion->refresh();
            });
        } catch (\Throwable $error) {
            if ($rutaGuardada !== null) {
                Storage::disk(self::DISCO)->delete($rutaGuardada);
            }

            throw $error;
        }
    }

    /**
     * @param  DatosCotizacion  $datos
     */
    public function actualizar(CotizacionProveedor $cotizacion, array $datos, ?UploadedFile $archivo, bool $quitarArchivo): CotizacionProveedor
    {
        $rutaAnterior = null;
        $rutaNueva = null;

        try {
            $resultado = DB::transaction(function () use ($cotizacion, $datos, $archivo, $quitarArchivo, &$rutaAnterior, &$rutaNueva): CotizacionProveedor {
                $cotizacion = $this->bloquear($cotizacion, [EstadoCotizacionProveedor::Recibida], 'Solo se editan cotizaciones recibidas (no seleccionadas ni convertidas).');
                $this->validarSolicitud($datos['solicitud_compra_id'] ?? null);

                $cotizacion->fill($this->datosEncabezado($datos))->save();
                $this->reemplazarLineas($cotizacion, $datos['lineas']);

                if ($archivo !== null || $quitarArchivo) {
                    $rutaAnterior = $cotizacion->archivo_ruta;
                    $cotizacion->forceFill(['archivo_ruta' => null, 'archivo_nombre' => null, 'archivo_tipo_mime' => null, 'archivo_tamano_bytes' => null])->save();
                }

                if ($archivo !== null) {
                    $rutaNueva = $this->guardarArchivo($cotizacion, $archivo);
                }

                return $cotizacion->refresh();
            });
        } catch (\Throwable $error) {
            if ($rutaNueva !== null) {
                Storage::disk(self::DISCO)->delete($rutaNueva);
            }

            throw $error;
        }

        if ($rutaAnterior !== null) {
            Storage::disk(self::DISCO)->delete($rutaAnterior);
        }

        return $resultado;
    }

    /**
     * Marca la cotización como ganadora; las demás de la misma solicitud quedan descartadas.
     */
    public function seleccionar(CotizacionProveedor $cotizacion, User $actor): CotizacionProveedor
    {
        return DB::transaction(function () use ($cotizacion, $actor): CotizacionProveedor {
            $cotizacion = $this->bloquear($cotizacion, [EstadoCotizacionProveedor::Recibida, EstadoCotizacionProveedor::Descartada], 'Solo se selecciona una cotización recibida o descartada.');

            if (! $cotizacion->estaVigente(CarbonImmutable::now(Formato::zonaHoraria())->toDateString())) {
                throw ValidationException::withMessages(['vigente_hasta' => 'La cotización ya no está vigente; registra una cotización actualizada del proveedor.']);
            }

            if ($cotizacion->solicitud_compra_id !== null) {
                /** @var SolicitudCompra $solicitud */
                $solicitud = SolicitudCompra::query()->whereKey($cotizacion->solicitud_compra_id)->lockForUpdate()->firstOrFail();

                if (! in_array($solicitud->estado, [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada], true)) {
                    throw ValidationException::withMessages(['estado' => "La solicitud {$solicitud->folio} ya no admite selección de cotización."]);
                }

                CotizacionProveedor::query()
                    ->where('solicitud_compra_id', $solicitud->id)
                    ->whereKeyNot($cotizacion->id)
                    ->whereIn('estado', [EstadoCotizacionProveedor::Recibida, EstadoCotizacionProveedor::Seleccionada])
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (CotizacionProveedor $otra) => $otra->update(['estado' => EstadoCotizacionProveedor::Descartada]));
            }

            $cotizacion->update([
                'estado' => EstadoCotizacionProveedor::Seleccionada,
                'seleccionada_por' => $actor->getKey(),
                'seleccionada_en' => now(),
            ]);

            return $cotizacion;
        });
    }

    /**
     * Genera la orden de compra (borrador) con los precios ofertados de la cotización seleccionada. Si la
     * cotización es de una solicitud, la solicitud debe estar aprobada; la orden la referencia y la solicitud
     * queda convertida.
     */
    public function generarOrden(CotizacionProveedor $cotizacion, ?int $almacenId, string $fechaEmision, User $actor): OrdenCompra
    {
        return DB::transaction(function () use ($cotizacion, $almacenId, $fechaEmision, $actor): OrdenCompra {
            $cotizacion = $this->bloquear($cotizacion, [EstadoCotizacionProveedor::Seleccionada], 'Solo se genera la orden de la cotización seleccionada.');
            $solicitud = null;

            if ($cotizacion->solicitud_compra_id !== null) {
                $solicitud = $this->solicitudes->bloquear(
                    SolicitudCompra::query()->findOrFail($cotizacion->solicitud_compra_id),
                    [EstadoSolicitudCompra::Aprobada],
                    'La solicitud de la cotización debe estar aprobada (y sin orden) para generar la orden de compra.',
                );
                $almacenId = $solicitud->almacen_id;
            }

            if ($almacenId === null) {
                throw ValidationException::withMessages(['almacen_id' => 'Indica el almacén que recibirá la mercancía.']);
            }

            /** @var Proveedor $proveedor */
            $proveedor = $cotizacion->proveedor()->withTrashed()->firstOrFail();

            if (! $proveedor->activo || $proveedor->trashed()) {
                throw ValidationException::withMessages(['proveedor_id' => 'El proveedor está inactivo.']);
            }

            $orden = $this->ordenes->crear([
                'proveedor_id' => $proveedor->id,
                'almacen_id' => $almacenId,
                'solicitud_compra_id' => $solicitud?->id,
                'fecha_emision' => $fechaEmision,
                'fecha_esperada' => $cotizacion->dias_entrega !== null
                    ? CarbonImmutable::parse($fechaEmision)->addDays($cotizacion->dias_entrega)->toDateString()
                    : null,
                'notas' => "Generada desde la cotización {$cotizacion->folio}".($cotizacion->referencia_proveedor !== null ? " (ref. proveedor {$cotizacion->referencia_proveedor})" : '').'.',
                'lineas' => array_values($cotizacion->lineas()->orderBy('id')->get()->map(fn (LineaCotizacionProveedor $linea): array => [
                    'articulo_inventario_id' => $linea->articulo_inventario_id,
                    'descripcion' => $linea->descripcion,
                    'cantidad' => $linea->cantidad,
                    'costo_unitario' => $linea->costo_unitario,
                    'impuesto_id' => $linea->impuesto_id,
                ])->all()),
            ], $actor);

            $cotizacion->update(['estado' => EstadoCotizacionProveedor::Convertida, 'orden_compra_id' => $orden->id]);

            if ($solicitud !== null) {
                $this->solicitudes->marcarConvertida($solicitud, $orden);
            }

            $this->auditoria->registrar(
                accion: 'convertir',
                modulo: 'compras',
                entidad: $cotizacion,
                descripcion: "Cotización {$cotizacion->folio} convertida en la orden {$orden->folio}",
                contexto: ['orden_compra_id' => $orden->id],
                usuario: $actor,
            );

            return $orden;
        });
    }

    /**
     * @param  DatosCotizacion  $datos
     * @return array<string, mixed>
     */
    private function datosEncabezado(array $datos): array
    {
        return [
            'proveedor_id' => $datos['proveedor_id'],
            'solicitud_compra_id' => $datos['solicitud_compra_id'] ?? null,
            'referencia_proveedor' => $datos['referencia_proveedor'] ?? null,
            'fecha_cotizacion' => $datos['fecha_cotizacion'],
            'vigente_hasta' => $datos['vigente_hasta'] ?? null,
            'dias_entrega' => $datos['dias_entrega'] ?? null,
            'condiciones' => $datos['condiciones'] ?? null,
        ];
    }

    private function validarSolicitud(?int $solicitudId): void
    {
        if ($solicitudId === null) {
            return;
        }

        $solicitud = SolicitudCompra::query()->findOrFail($solicitudId);

        if (! in_array($solicitud->estado, [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada], true)) {
            throw ValidationException::withMessages(['solicitud_compra_id' => "La solicitud {$solicitud->folio} no está enviada ni aprobada."]);
        }
    }

    /**
     * @param  list<LineaCotizacion>  $lineas
     */
    private function reemplazarLineas(CotizacionProveedor $cotizacion, array $lineas): void
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos una línea.']);
        }

        $cotizacion->lineas()->delete();
        $subtotal = 0;
        $impuestos = 0;

        foreach ($lineas as $indice => $linea) {
            $articulo = ArticuloInventario::query()->with(['material', 'variante.producto'])->findOrFail($linea['articulo_inventario_id']);
            $lineaSolicitudId = $linea['linea_solicitud_compra_id'] ?? null;

            if ($lineaSolicitudId !== null) {
                $valida = $cotizacion->solicitud_compra_id !== null && DB::table('lineas_solicitud_compra')
                    ->where('id', $lineaSolicitudId)
                    ->where('solicitud_compra_id', $cotizacion->solicitud_compra_id)
                    ->where('articulo_inventario_id', $articulo->id)
                    ->exists();

                if (! $valida) {
                    throw ValidationException::withMessages(["lineas.{$indice}.linea_solicitud_compra_id" => 'La línea no corresponde a un artículo de la solicitud.']);
                }
            }

            $cantidad = Decimal::normalizar((string) $linea['cantidad']);
            $costo = Decimal::normalizar($linea['costo_unitario'], Decimal::ESCALA_COSTO);
            $tasa = isset($linea['impuesto_id'])
                ? Decimal::normalizar(Impuesto::query()->findOrFail($linea['impuesto_id'])->tasa, Decimal::ESCALA_COSTO)
                : '0';

            $subtotalLinea = Decimal::importeCentavos($cantidad, $costo);
            $impuestoLinea = Decimal::redondearEntero(Decimal::multiplicar((string) $subtotalLinea, $tasa));

            LineaCotizacionProveedor::query()->create([
                'cotizacion_proveedor_id' => $cotizacion->id,
                'linea_solicitud_compra_id' => $lineaSolicitudId,
                'articulo_inventario_id' => $articulo->id,
                'descripcion' => mb_substr($articulo->nombreVisible(), 0, 200),
                'cantidad' => $cantidad,
                'costo_unitario' => $costo,
                'impuesto_id' => $linea['impuesto_id'] ?? null,
                'tasa_impuesto' => $tasa,
                'subtotal_centavos' => $subtotalLinea,
                'impuestos_centavos' => $impuestoLinea,
            ]);

            $subtotal += $subtotalLinea;
            $impuestos += $impuestoLinea;
        }

        $cotizacion->forceFill([
            'subtotal_centavos' => $subtotal,
            'impuestos_centavos' => $impuestos,
            'total_centavos' => $subtotal + $impuestos,
        ])->save();
    }

    private function guardarArchivo(CotizacionProveedor $cotizacion, UploadedFile $archivo): string
    {
        $extension = strtolower($archivo->getClientOriginalExtension() !== '' ? $archivo->getClientOriginalExtension() : ($archivo->extension() ?? 'bin'));
        $ruta = $archivo->storeAs("cotizaciones-proveedor/{$cotizacion->id}", Str::uuid()->toString().'.'.$extension, self::DISCO);

        if ($ruta === false) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo.']);
        }

        $cotizacion->forceFill([
            'archivo_ruta' => $ruta,
            'archivo_nombre' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'archivo_tipo_mime' => mb_substr((string) $archivo->getMimeType(), 0, 100),
            'archivo_tamano_bytes' => (int) $archivo->getSize(),
        ])->save();

        return $ruta;
    }

    /**
     * @param  list<EstadoCotizacionProveedor>  $permitidos
     */
    private function bloquear(CotizacionProveedor $cotizacion, array $permitidos, string $mensaje): CotizacionProveedor
    {
        /** @var CotizacionProveedor $bloqueada */
        $bloqueada = CotizacionProveedor::query()->whereKey($cotizacion->getKey())->lockForUpdate()->firstOrFail();

        if (! in_array($bloqueada->estado, $permitidos, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }

        return $bloqueada;
    }
}
