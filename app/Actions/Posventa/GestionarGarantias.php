<?php

namespace App\Actions\Posventa;

use App\Actions\Comercial\CrearNotaCredito;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoDevolucion;
use App\Enums\EstadoReclamacionGarantia;
use App\Enums\EstadoVentaMostrador;
use App\Enums\FuenteGarantia;
use App\Enums\MotivoNotaCredito;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionGarantia;
use App\Models\Cliente;
use App\Models\Garantia;
use App\Models\LineaDevolucion;
use App\Models\LineaNotaCredito;
use App\Models\LineaVenta;
use App\Models\PoliticaGarantiaProducto;
use App\Models\PoliticaPosventa;
use App\Models\ReclamacionGarantia;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\Venta;
use App\Models\VentaSesionCaja;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Garantías por línea de venta y sus reclamaciones.
 *
 * Vigencia: la de `politicas_garantia_producto` del producto o, si no hay, `politicas_posventa.dias_garantia`. Sin
 * ninguna configurada la línea no tiene garantía (no se inventan plazos). La garantía se registra con su vigencia
 * fija la primera vez que se consulta o reclama (`asegurarDeVenta`) y nunca se recalcula.
 *
 * Reclamación: solicitada → en diagnóstico → resuelta (reparación, reposición con salida de inventario, nota de
 * crédito) | rechazada con motivo; cancelable antes de resolver. Una sola reclamación activa por garantía.
 */
class GestionarGarantias
{
    public function __construct(
        private readonly CrearNotaCredito $notas,
        private readonly MovimientosInventarioPosventa $inventario,
        private readonly RegistrarEventoPosventa $eventos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * Registra (una vez) la garantía de cada línea de producto de la venta que tenga vigencia configurada.
     *
     * @return Collection<int, Garantia>
     */
    public function asegurarDeVenta(Venta $venta): Collection
    {
        $politica = PoliticaPosventa::vigente();
        $existentes = Garantia::query()->where('venta_id', $venta->id)->pluck('linea_venta_id')->all();

        foreach ($venta->lineas()->where('concepto', ConceptoLinea::Producto)->whereNotIn('id', $existentes)->get() as $linea) {
            $vigencia = $this->vigencia($linea, $politica);

            if ($vigencia === null) {
                continue;
            }

            [$dias, $fuente, $cobertura] = $vigencia;
            $inicio = CarbonImmutable::instance($venta->reconocida_en);

            try {
                Garantia::query()->forceCreate([
                    'linea_venta_id' => $linea->id,
                    'venta_id' => $venta->id,
                    'cliente_id' => $venta->cliente_id,
                    'variante_producto_id' => $linea->variante_producto_id,
                    'descripcion' => $linea->descripcion,
                    'cantidad' => Decimal::normalizar($linea->cantidad),
                    'fuente' => $fuente,
                    'dias_vigencia' => $dias,
                    'cobertura' => $cobertura,
                    'inicia_en' => $inicio,
                    'vence_en' => $inicio->setTimezone(Formato::zonaHoraria())->addDays($dias)->endOfDay()->utc(),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Otra solicitud la registró al mismo tiempo: se conserva la primera.
            }
        }

        return Garantia::query()->where('venta_id', $venta->id)->orderBy('id')->get();
    }

    public function asegurarDeCliente(Cliente $cliente): void
    {
        Venta::query()->where('cliente_id', $cliente->id)->orderBy('id')->each(fn (Venta $venta) => $this->asegurarDeVenta($venta));
    }

    /**
     * @throws ValidationException
     */
    public function reclamar(Garantia $garantia, OrigenPosventa $origen, string $cantidad, string $descripcionFalla, User $usuario, string $claveIdempotencia): ReclamacionGarantia
    {
        $clave = "reclamacion:{$claveIdempotencia}";

        if (($existente = ReclamacionGarantia::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        if (! $garantia->estaVigente()) {
            throw ValidationException::withMessages(['garantia' => 'La garantía venció el '.Formato::fechaHora($garantia->vence_en).'.']);
        }

        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($garantia, $origen, $cantidad, $descripcionFalla, $usuario, $clave): ReclamacionGarantia {
            /** @var Garantia $garantia */
            $garantia = Garantia::query()->whereKey($garantia->id)->lockForUpdate()->firstOrFail();

            if ($garantia->reclamaciones()->whereIn('estado', EstadoReclamacionGarantia::activos())->exists()) {
                throw ValidationException::withMessages(['garantia' => 'Ya hay una reclamación en curso para este producto.']);
            }

            $this->asegurarCantidadReclamable($garantia, $cantidad);

            $reclamacion = ReclamacionGarantia::query()->forceCreate([
                'folio' => $this->folios->siguiente('reclamacion_garantia'),
                'garantia_id' => $garantia->id,
                'cliente_id' => $garantia->cliente_id,
                'origen' => $origen,
                'estado' => EstadoReclamacionGarantia::Solicitada,
                'cantidad' => $cantidad,
                'descripcion_falla' => mb_substr($descripcionFalla, 0, 1000),
                'solicitada_por' => $usuario->id,
                'clave_idempotencia' => $clave,
            ]);

            $this->eventos->ejecutar($reclamacion, 'solicitud', "Reclamación {$reclamacion->folio} registrada desde {$origen->etiqueta()}", $usuario, null, EstadoReclamacionGarantia::Solicitada->value);
            $this->auditoria->registrar('reclamar_garantia', 'posventa', $reclamacion, [], ['folio' => $reclamacion->folio, 'garantia_id' => $garantia->id, 'origen' => $origen->value], "Reclamación {$reclamacion->folio}", usuario: $usuario);

            return $reclamacion;
        });
    }

    /**
     * Registra o actualiza el diagnóstico (pasa a «en diagnóstico»).
     *
     * @throws ValidationException
     */
    public function diagnosticar(ReclamacionGarantia $reclamacion, string $diagnostico, User $usuario): ReclamacionGarantia
    {
        return DB::transaction(function () use ($reclamacion, $diagnostico, $usuario): ReclamacionGarantia {
            $reclamacion = $this->bloquear($reclamacion);
            $anterior = $reclamacion->estado;
            $anterior->asegurarTransicionA(EstadoReclamacionGarantia::EnDiagnostico);

            $reclamacion->forceFill([
                'estado' => EstadoReclamacionGarantia::EnDiagnostico,
                'diagnostico' => mb_substr($diagnostico, 0, 1000),
                'diagnosticada_por' => $usuario->id,
                'diagnosticada_en' => CarbonImmutable::now(),
            ])->save();

            $this->eventos->ejecutar($reclamacion, 'diagnostico', 'Diagnóstico registrado', $usuario, $anterior->value, EstadoReclamacionGarantia::EnDiagnostico->value, datos: ['diagnostico' => $reclamacion->diagnostico]);
            $this->auditoria->registrar('diagnosticar_garantia', 'posventa', $reclamacion, ['estado' => $anterior->value], ['estado' => 'en_diagnostico'], "Diagnóstico de {$reclamacion->folio}", usuario: $usuario);

            return $reclamacion;
        });
    }

    /**
     * Resuelve una reclamación diagnosticada. La nota de crédito exige además `comercial.notas_credito.crear`.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function resolver(ReclamacionGarantia $reclamacion, ResolucionGarantia $resolucion, User $usuario, ?string $detalle = null, ?int $costoReparacionCentavos = null): ReclamacionGarantia
    {
        if ($reclamacion->estado === EstadoReclamacionGarantia::Resuelta) {
            return $reclamacion;
        }

        if ($resolucion === ResolucionGarantia::NotaCredito && ! $usuario->can('comercial.notas_credito.crear')) {
            throw new AuthorizationException('Resolver con nota de crédito requiere el permiso para emitir notas de crédito.');
        }

        if ($costoReparacionCentavos !== null && $costoReparacionCentavos < 0) {
            throw ValidationException::withMessages(['costo' => 'El costo no puede ser negativo.']);
        }

        return DB::transaction(function () use ($reclamacion, $resolucion, $usuario, $detalle, $costoReparacionCentavos): ReclamacionGarantia {
            $reclamacion = $this->bloquear($reclamacion);

            if ($reclamacion->estado === EstadoReclamacionGarantia::Resuelta) {
                return $reclamacion;
            }

            $anterior = $reclamacion->estado;

            if ($anterior !== EstadoReclamacionGarantia::EnDiagnostico) {
                throw ValidationException::withMessages(['estado' => 'Registra el diagnóstico antes de resolver la reclamación.']);
            }

            /** @var Garantia $garantia */
            $garantia = Garantia::query()->whereKey($reclamacion->garantia_id)->lockForUpdate()->firstOrFail();
            /** @var LineaVenta $linea */
            $linea = $garantia->lineaVenta()->firstOrFail();
            $cantidad = Decimal::normalizar($reclamacion->cantidad);

            if ($resolucion !== ResolucionGarantia::Reparacion) {
                $this->asegurarCantidadReclamable($garantia, $cantidad);
            }
            $clave = "garantia:{$reclamacion->id}";
            $cambios = ['resolucion' => $resolucion, 'detalle_resolucion' => $detalle !== null ? mb_substr($detalle, 0, 1000) : null, 'resuelta_por' => $usuario->id, 'resuelta_en' => CarbonImmutable::now()];

            if ($resolucion === ResolucionGarantia::Reparacion) {
                $cambios['costo_centavos'] = $costoReparacionCentavos;
            } elseif ($resolucion === ResolucionGarantia::Reposicion) {
                $movimiento = $this->inventario->reponer($linea, $cantidad, $reclamacion, $clave, $usuario, $reclamacion->folio);
                $cambios['movimiento_inventario_id'] = $movimiento?->id;
                $cambios['costo_centavos'] = $movimiento !== null ? abs($movimiento->costo_total_centavos) : $costoReparacionCentavos;
            } else {
                $nota = $this->notas->ejecutar(
                    $linea->venta()->firstOrFail(),
                    MotivoNotaCredito::Devolucion,
                    [['linea_venta_id' => $linea->id, 'cantidad' => $cantidad, 'revendible' => false]],
                    $usuario,
                    $clave,
                    "Garantía {$reclamacion->folio}",
                );
                $cambios['nota_credito_id'] = $nota->id;
            }

            $reclamacion->forceFill(['estado' => EstadoReclamacionGarantia::Resuelta, ...$cambios])->save();
            $this->eventos->ejecutar($reclamacion, 'resolucion', "Resuelta: {$resolucion->etiqueta()}", $usuario, $anterior->value, EstadoReclamacionGarantia::Resuelta->value);
            $this->auditoria->registrar('resolver_garantia', 'posventa', $reclamacion, ['estado' => $anterior->value], ['estado' => 'resuelta', 'resolucion' => $resolucion->value, 'nota_credito_id' => $cambios['nota_credito_id'] ?? null, 'movimiento_inventario_id' => $cambios['movimiento_inventario_id'] ?? null], "Reclamación {$reclamacion->folio} resuelta", $detalle, usuario: $usuario);

            return $reclamacion;
        });
    }

    /**
     * @throws ValidationException
     */
    public function rechazar(ReclamacionGarantia $reclamacion, string $motivo, User $usuario): ReclamacionGarantia
    {
        return $this->cerrar($reclamacion, EstadoReclamacionGarantia::Rechazada, $motivo, $usuario);
    }

    /**
     * @throws ValidationException
     */
    public function cancelar(ReclamacionGarantia $reclamacion, string $motivo, User $usuario): ReclamacionGarantia
    {
        return $this->cerrar($reclamacion, EstadoReclamacionGarantia::Cancelada, $motivo, $usuario);
    }

    /**
     * Días, fuente y cobertura de la garantía de una línea; null si no hay vigencia configurada.
     *
     * @return array{0: int, 1: FuenteGarantia, 2: string|null}|null
     */
    public function vigencia(LineaVenta $linea, ?PoliticaPosventa $politica = null): ?array
    {
        $productoId = $linea->variante_producto_id !== null
            ? VarianteProducto::query()->withTrashed()->whereKey($linea->variante_producto_id)->value('producto_id')
            : null;
        $propia = $productoId !== null ? PoliticaGarantiaProducto::query()->where('producto_id', $productoId)->first() : null;

        if ($propia !== null) {
            return [$propia->dias_vigencia, FuenteGarantia::Producto, $propia->cobertura];
        }

        $dias = ($politica ?? PoliticaPosventa::vigente())->dias_garantia;

        return $dias === null ? null : [$dias, FuenteGarantia::Politica, null];
    }

    /**
     * Unidades de la garantía que todavía pueden reclamarse: las garantizadas menos las acreditadas con nota de crédito
     * (devoluciones, cancelaciones de ticket, garantías resueltas con nota), las que están en una devolución en curso y
     * las ya repuestas por garantía. Una venta de mostrador cancelada (aun sin nota, total cero) anula su garantía.
     */
    public function cantidadReclamable(Garantia $garantia): string
    {
        $cancelada = VentaSesionCaja::query()
            ->where('venta_id', $garantia->venta_id)
            ->where('estado', EstadoVentaMostrador::Cancelada)
            ->exists();

        if ($cancelada) {
            return Decimal::normalizar('0');
        }

        $sumar = fn (iterable $cantidades): string => collect($cantidades)
            ->reduce(fn (string $suma, mixed $valor): string => Decimal::sumar($suma, Decimal::normalizar((string) $valor)), '0');

        $acreditada = $sumar(LineaNotaCredito::query()->where('linea_venta_id', $garantia->linea_venta_id)->pluck('cantidad'));
        $enDevolucion = $sumar(LineaDevolucion::query()
            ->where('linea_venta_id', $garantia->linea_venta_id)
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereIn('estado', [EstadoDevolucion::Solicitada, EstadoDevolucion::Aprobada, EstadoDevolucion::Recibida]))
            ->pluck('cantidad'));
        $repuesta = $sumar($garantia->reclamaciones()
            ->where('estado', EstadoReclamacionGarantia::Resuelta)
            ->where('resolucion', ResolucionGarantia::Reposicion)
            ->pluck('cantidad'));

        $disponible = Decimal::restar(Decimal::normalizar($garantia->cantidad), Decimal::sumar(Decimal::sumar($acreditada, $enDevolucion), $repuesta));

        return Decimal::esPositivo($disponible) ? $disponible : Decimal::normalizar('0');
    }

    /**
     * @throws ValidationException
     */
    private function asegurarCantidadReclamable(Garantia $garantia, string $cantidad): void
    {
        $disponible = $this->cantidadReclamable($garantia);

        if (! Decimal::esPositivo($disponible)) {
            throw ValidationException::withMessages(['cantidad' => 'La garantía ya no cubre unidades: la venta se canceló, se devolvió, se acreditó o ya se repuso.']);
        }

        if (Decimal::comparar($cantidad, $disponible) > 0) {
            throw ValidationException::withMessages(['cantidad' => "La cantidad no puede exceder {$disponible} (unidades garantizadas que no se han devuelto, acreditado ni repuesto)."]);
        }
    }

    private function bloquear(ReclamacionGarantia $reclamacion): ReclamacionGarantia
    {
        return ReclamacionGarantia::query()->whereKey($reclamacion->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function cerrar(ReclamacionGarantia $reclamacion, EstadoReclamacionGarantia $destino, string $motivo, User $usuario): ReclamacionGarantia
    {
        return DB::transaction(function () use ($reclamacion, $destino, $motivo, $usuario): ReclamacionGarantia {
            $reclamacion = $this->bloquear($reclamacion);
            $anterior = $reclamacion->estado;

            if ($anterior === $destino) {
                return $reclamacion;
            }

            $anterior->asegurarTransicionA($destino);
            $rechazo = $destino === EstadoReclamacionGarantia::Rechazada;
            $reclamacion->forceFill([
                'estado' => $destino,
                ...($rechazo
                    ? ['motivo_rechazo' => mb_substr($motivo, 0, 500), 'rechazada_por' => $usuario->id, 'rechazada_en' => CarbonImmutable::now()]
                    : ['motivo_cancelacion' => mb_substr($motivo, 0, 500), 'cancelada_por' => $usuario->id, 'cancelada_en' => CarbonImmutable::now()]),
            ])->save();

            $this->eventos->ejecutar($reclamacion, 'estado', "{$destino->etiqueta()}: {$motivo}", $usuario, $anterior->value, $destino->value);
            $this->auditoria->registrar("garantia_{$destino->value}", 'posventa', $reclamacion, ['estado' => $anterior->value], ['estado' => $destino->value], "Reclamación {$reclamacion->folio}: {$destino->etiqueta()}", $motivo, usuario: $usuario);

            return $reclamacion;
        });
    }
}
