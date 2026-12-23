<?php

namespace App\Support\Produccion;

use App\Models\ConsumoOrdenProduccion;
use App\Models\EventoOrdenProduccion;
use App\Models\OrdenProduccion;
use App\Models\TiempoOrdenProduccion;
use App\Services\Costeo\CostoRealOrdenProduccion;
use App\Support\Formato;

/**
 * Datos de una OP para las pantallas del ERP. Los costos solo se arman cuando el llamador lo indica (permiso
 * `produccion.costos.consultar`); la hoja de taller y la pantalla táctil nunca los reciben.
 */
class PresentadorOrdenProduccion
{
    public function __construct(private readonly CostoRealOrdenProduccion $costoReal) {}

    /**
     * Encabezado de la OP, sin costos.
     *
     * @return array<string, mixed>
     */
    public function resumen(OrdenProduccion $orden): array
    {
        $orden->loadMissing(['producto:id,nombre', 'variante:id,nombre,sku', 'almacen:id,nombre', 'maquina:id,codigo,nombre,estado', 'pedido:id,folio', 'versionReceta:id,numero']);

        return [
            'id' => $orden->id,
            'folio' => $orden->folio,
            'estado' => $orden->estado->value,
            'estado_etiqueta' => $orden->estado->etiqueta(),
            'origen' => $orden->origen->value,
            'origen_etiqueta' => $orden->origen->etiqueta(),
            'prioridad' => $orden->prioridad,
            'prioridad_etiqueta' => $orden->etiquetaPrioridad(),
            'producto' => $orden->producto->nombre,
            'variante' => $orden->variante !== null ? ($orden->variante->nombre ?? 'Predeterminada') : null,
            'sku' => $orden->variante?->sku,
            'almacen' => $orden->almacen->nombre,
            'maquina' => $orden->maquina !== null ? [
                'id' => $orden->maquina->id,
                'nombre' => "{$orden->maquina->codigo} · {$orden->maquina->nombre}",
                'disponible' => $orden->maquina->estaDisponible(),
                'estado_etiqueta' => $orden->maquina->estado->etiqueta(),
            ] : null,
            'pedido' => $orden->pedido !== null ? ['id' => $orden->pedido->id, 'folio' => $orden->pedido->folio] : null,
            'numero_division' => $orden->numero_division,
            'version_receta' => $orden->versionReceta?->numero,
            'cantidad_planeada' => $orden->cantidad_planeada,
            'cantidad_producida' => $orden->cantidad_producida,
            'cantidad_aprobada' => $orden->cantidad_aprobada,
            'cantidad_rechazada' => $orden->cantidad_rechazada,
            'fecha_compromiso' => $orden->fecha_compromiso?->toDateString(),
            'planificada_en' => Formato::fechaHora($orden->planificada_en),
            'liberada_en' => Formato::fechaHora($orden->liberada_en),
            'iniciada_en' => Formato::fechaHora($orden->iniciada_en),
            'terminada_en' => Formato::fechaHora($orden->terminada_en),
            'motivo_pausa' => $orden->motivo_pausa,
            'motivo_rechazo' => $orden->motivo_rechazo,
            'motivo_cancelacion' => $orden->motivo_cancelacion,
            'notas' => $orden->notas,
            'es_final' => $orden->estado->esFinal(),
        ];
    }

    /**
     * Consumos por componente. Con `$conCostos` agrega costos unitarios y totales.
     *
     * @return list<array<string, mixed>>
     */
    public function consumos(OrdenProduccion $orden, bool $conCostos): array
    {
        return array_values($orden->consumos()->with(['articulo.unidadMedida:id,clave'])->orderBy('id')->get()
            ->map(function (ConsumoOrdenProduccion $consumo) use ($conCostos): array {
                $fila = [
                    'id' => $consumo->id,
                    'articulo' => $consumo->articulo->nombreVisible(),
                    'tipo_etiqueta' => $consumo->tipo->etiqueta(),
                    'unidad' => $consumo->articulo->unidadMedida->clave,
                    'cantidad_estimada' => $consumo->cantidad_estimada,
                    'cantidad_real' => $consumo->cantidad_real,
                    'cantidad_recuperada' => $consumo->cantidad_recuperada,
                ];

                return $conCostos ? $fila + [
                    'costo_estimado_unitario' => $consumo->costo_estimado_unitario_centavos,
                    'costo_unitario' => $consumo->costo_unitario_centavos,
                    'costo_total_centavos' => $consumo->costo_total_centavos,
                ] : $fila;
            })->all());
    }

    /**
     * Tiempos registrados (vigentes y anulados), sin tarifas.
     *
     * @return list<array<string, mixed>>
     */
    public function tiempos(OrdenProduccion $orden): array
    {
        return array_values($orden->tiempos()->with(['operacion:id,nombre', 'maquina:id,codigo,nombre', 'empleado:id,nombres,apellidos'])->orderByDesc('inicio')->get()
            ->map(fn (TiempoOrdenProduccion $tiempo): array => [
                'id' => $tiempo->id,
                'tipo' => $tiempo->tipo->value,
                'tipo_etiqueta' => $tiempo->tipo->etiqueta(),
                'operacion' => $tiempo->operacion?->nombre,
                'maquina' => $tiempo->maquina !== null ? "{$tiempo->maquina->codigo} · {$tiempo->maquina->nombre}" : null,
                'empleado' => $tiempo->empleado?->nombre_completo,
                'inicio' => Formato::fechaHora($tiempo->inicio),
                'fin' => Formato::fechaHora($tiempo->fin),
                'minutos' => $tiempo->minutos,
                'anulado' => $tiempo->anulado_en !== null,
                'motivo_anulacion' => $tiempo->motivo_anulacion,
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function eventos(OrdenProduccion $orden): array
    {
        return array_values($orden->eventos()->with('usuario:id,name')->orderBy('id')->get()
            ->map(fn (EventoOrdenProduccion $evento): array => [
                'id' => $evento->id,
                'estado_anterior' => $evento->estado_anterior?->etiqueta(),
                'estado_nuevo' => $evento->estado_nuevo->etiqueta(),
                'motivo' => $evento->motivo,
                'usuario' => $evento->usuario?->name,
                'ocurrio_en' => Formato::fechaHora($evento->ocurrio_en),
            ])->all());
    }

    /**
     * Operaciones congeladas al planificar (o vacías si la OP sigue en borrador), sin tarifas ni importes.
     *
     * @return list<array{id: int, nombre: string, maquina: string|null, tipo_maquina: string|null, horas_maquina: string, horas_mano_obra: string}>
     */
    public function operaciones(OrdenProduccion $orden): array
    {
        $operaciones = $orden->instantanea_costo_estandar['operaciones'] ?? [];

        if (! is_array($operaciones)) {
            return [];
        }

        $resultado = [];

        foreach ($operaciones as $operacion) {
            if (! is_array($operacion)) {
                continue;
            }

            $resultado[] = [
                'id' => (int) $operacion['operacion_receta_id'],
                'nombre' => (string) $operacion['nombre'],
                'maquina' => isset($operacion['maquina']) ? (string) $operacion['maquina'] : null,
                'tipo_maquina' => isset($operacion['tipo_maquina']) ? (string) $operacion['tipo_maquina'] : null,
                'horas_maquina' => (string) $operacion['horas_maquina'],
                'horas_mano_obra' => (string) $operacion['horas_mano_obra'],
            ];
        }

        return $resultado;
    }

    /**
     * Costo estimado (instantánea), costo real (vigente si la OP sigue abierta) y varianzas. Solo con permiso de costos.
     *
     * @return array{estimado: array<string, int>, real: array<string, int|null>, varianzas: array<string, int|null>, merma_centavos: int, minutos: array<string, string>}
     */
    public function costos(OrdenProduccion $orden): array
    {
        $estimado = [];
        $real = [];

        foreach (OrdenProduccion::COMPONENTES_COSTO as $componente) {
            $estimado[$componente] = (int) $orden->getAttribute("costo_estimado_{$componente}_centavos");
            $real[$componente] = (int) $orden->getAttribute("costo_real_{$componente}_centavos");
        }

        $varianzas = [];
        $minutos = [];

        if ($orden->instantanea_costo_estandar !== null && $orden->iniciada_en !== null) {
            $calculo = $this->costoReal->calcular($orden);
            $varianzas = $calculo['varianzas'];
            $minutos = $calculo['minutos'];

            if (! $orden->estado->esFinal()) {
                $real = $calculo['real'];
            }
        }

        return ['estimado' => $estimado, 'real' => $real, 'varianzas' => $varianzas, 'merma_centavos' => $orden->costo_merma_centavos, 'minutos' => $minutos];
    }
}
