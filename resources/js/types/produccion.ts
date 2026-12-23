import type { OpcionSelector } from './admin';

export type EstadoVersionReceta = 'borrador' | 'activa' | 'retirada';

export type TipoComponenteReceta = 'material' | 'empaque' | 'insumo';

export type RecetaFila = {
    id: number;
    nombre: string;
    producto: string;
    variante: string | null;
    version_activa: number | null;
    vigente_desde: string | null;
    versiones: number;
    activo: boolean;
};

export type RecetaDatos = {
    id: number;
    nombre: string;
    producto_id: number;
    producto: string;
    variante: string | null;
    activo: boolean;
};

export type VersionRecetaFila = {
    id: number;
    numero: number;
    estado: EstadoVersionReceta;
    estado_etiqueta: string;
    vigente_desde: string | null;
    retirada_en: string | null;
    usada: boolean;
    editable: boolean;
    componentes: number;
    operaciones: number;
    notas: string | null;
};

export type VersionRecetaDatos = {
    id: number;
    numero: number;
    estado: EstadoVersionReceta;
    estado_etiqueta: string;
    vigente_desde: string | null;
    retirada_en: string | null;
    usada: boolean;
    editable: boolean;
    notas: string | null;
    receta: {
        id: number;
        nombre: string;
        producto: string;
        variante: string | null;
    };
};

export type ComponenteReceta = {
    id: number;
    tipo: TipoComponenteReceta;
    tipo_etiqueta: string;
    articulo_inventario_id: number;
    articulo: string;
    sku: string | null;
    cantidad: string;
    unidad_medida_id: number;
    unidad: string;
    merma_porcentaje: string | null;
    notas: string | null;
};

export type OperacionReceta = {
    id: number;
    secuencia: number;
    nombre: string;
    tipo_maquina_id: number | null;
    tipo_maquina: string | null;
    maquina_id: number | null;
    maquina: string | null;
    minutos_maquina: string;
    unidades_por_lote: string;
    minutos_preparacion: string;
    minutos_mano_obra: string;
    notas: string | null;
};

export type OpcionesEditorReceta = {
    tiposComponente: OpcionSelector[];
    articulos: {
        id: number;
        nombre: string;
        sku: string | null;
        unidad_medida_id: number;
        unidad: string;
        magnitud: string;
    }[];
    unidades: { id: number; clave: string; nombre: string; magnitud: string }[];
    tiposMaquina: OpcionSelector[];
    maquinas: { id: number; etiqueta: string; tipo_maquina_id: number }[];
};

export type ProductoParaReceta = {
    id: number;
    nombre: string;
    variantes: { id: number; nombre: string; sku: string }[];
};

export type TarifaRegistro = {
    id: number;
    valor: string;
    vigente_desde: string | null;
    vigente_hasta: string | null;
    notas: string | null;
    registrada_por: string | null;
};

export type TarifaClave = {
    clave: string;
    etiqueta: string;
    unidad: string;
    descripcion: string;
    es_porcentaje: boolean;
    vigente: TarifaRegistro | null;
    programada: TarifaRegistro | null;
    historial: TarifaRegistro[];
};

export type TotalesCosto = {
    materiales: number;
    insumos: number;
    empaque: number;
    maquina: number;
    mano_obra: number;
    indirectos: number;
    otros: number;
    total: number;
    capitalizable: number;
    no_capitalizable: number;
};

export type LineaComponenteCosto = {
    componente_receta_id: number;
    tipo: TipoComponenteReceta;
    articulo_inventario_id: number;
    descripcion: string;
    cantidad_por_unidad: string;
    unidad: string;
    unidad_articulo: string;
    merma_porcentaje: string;
    consumo: string | null;
    costo_centavos_por_unidad: string;
    importe: string;
};

export type LineaOperacionCosto = {
    operacion_receta_id: number;
    secuencia: number;
    nombre: string;
    tipo_maquina: string | null;
    maquina_id: number | null;
    maquina: string | null;
    lotes: string;
    horas_maquina: string;
    horas_mano_obra: string;
    tarifa_maquina_centavos_por_hora: {
        depreciacion: string;
        energia: string;
        operativo: string;
        total: string;
    } | null;
    importe_maquina: string;
    importe_mano_obra: string;
};

/** Instantánea serializada de `ResultadoCostoEstandar::toArray()`. */
export type ResultadoCosto = {
    version_receta_id: number;
    cantidad: string;
    calculado_en: string;
    tarifas_vigentes_en: string;
    completo: boolean;
    faltantes: string[];
    componentes: LineaComponenteCosto[];
    operaciones: LineaOperacionCosto[];
    importes_sin_redondear: Record<string, string>;
    merma_incluida_centavos: string;
    totales: TotalesCosto | null;
    costo_unitario_centavos: string | null;
};

export type VarianteConMargen = {
    id: number;
    nombre: string;
    sku: string;
    precio_centavos: number;
    precio_neto_centavos: number;
    comision_estimada_centavos: number;
    margen: string | null;
    markup: string | null;
    margen_despues_comision: string | null;
};

export type CosteoFila = {
    id: number;
    nombre: string;
    producto: string;
    version: number;
    completo: boolean;
    faltantes: number;
    costo_unitario_centavos: number | null;
    variantes: VarianteConMargen[];
};

/* Órdenes de producción (PRODUCTION.md §1–§5). Cantidades como cadenas decimales; costos en centavos. */

export type EstadoOrdenProduccion =
    | 'borrador'
    | 'planificada'
    | 'en_cola'
    | 'en_proceso'
    | 'pausada'
    | 'control_calidad'
    | 'terminada'
    | 'rechazada'
    | 'cancelada';

export type OrdenProduccionFila = {
    id: number;
    folio: string;
    estado: EstadoOrdenProduccion;
    estado_etiqueta: string;
    origen_etiqueta: string;
    prioridad_etiqueta: string;
    producto: string;
    variante: string | null;
    pedido: string | null;
    maquina: string | null;
    cantidad_planeada: string;
    cantidad_aprobada: string;
    fecha_compromiso: string | null;
    creada_en: string | null;
    /** Solo con permiso de costos; de lo contrario null. */
    costo_real_total_centavos: number | null;
};

export type OrdenProduccionResumen = {
    id: number;
    folio: string;
    estado: EstadoOrdenProduccion;
    estado_etiqueta: string;
    origen: string;
    origen_etiqueta: string;
    prioridad: number;
    prioridad_etiqueta: string;
    producto: string;
    variante: string | null;
    sku: string | null;
    almacen: string;
    maquina: {
        id: number;
        nombre: string;
        disponible: boolean;
        estado_etiqueta: string;
    } | null;
    pedido: { id: number; folio: string } | null;
    numero_division: number;
    version_receta: number | null;
    cantidad_planeada: string;
    cantidad_producida: string;
    cantidad_aprobada: string;
    cantidad_rechazada: string;
    fecha_compromiso: string | null;
    planificada_en: string | null;
    liberada_en: string | null;
    iniciada_en: string | null;
    terminada_en: string | null;
    motivo_pausa: string | null;
    motivo_rechazo: string | null;
    motivo_cancelacion: string | null;
    notas: string | null;
    es_final: boolean;
};

export type ConsumoOrdenProduccion = {
    id: number;
    articulo: string;
    tipo_etiqueta: string;
    unidad: string;
    cantidad_estimada: string;
    cantidad_real: string | null;
    cantidad_recuperada: string;
    /** Presentes solo con permiso de costos. */
    costo_estimado_unitario?: string;
    costo_unitario?: string;
    costo_total_centavos?: number;
};

export type TiempoOrdenProduccion = {
    id: number;
    tipo: 'maquina' | 'mano_obra';
    tipo_etiqueta: string;
    operacion: string | null;
    maquina: string | null;
    empleado: string | null;
    inicio: string | null;
    fin: string | null;
    minutos: string;
    anulado: boolean;
    motivo_anulacion: string | null;
};

export type EventoOrdenProduccion = {
    id: number;
    estado_anterior: string | null;
    estado_nuevo: string;
    motivo: string | null;
    usuario: string | null;
    ocurrio_en: string | null;
};

export type OperacionCongelada = {
    id: number;
    nombre: string;
    maquina: string | null;
    tipo_maquina: string | null;
    horas_maquina: string;
    horas_mano_obra: string;
};

export type CostosOrdenProduccion = {
    estimado: Record<string, number>;
    real: Record<string, number | null>;
    varianzas: Record<string, number | null>;
    merma_centavos: number;
    minutos: Record<string, string>;
};

export type OpcionId = { id: number; nombre: string };

export type PermisosOrdenProduccion = {
    planificar: boolean;
    dividir: boolean;
    ejecutar: boolean;
    cancelar: boolean;
    cancelarEnProceso: boolean;
    verCostos: boolean;
};

export type TarjetaTablero = {
    id: number;
    folio: string;
    producto: string;
    variante: string | null;
    cantidad_planeada: string;
    prioridad: number;
    prioridad_etiqueta: string;
    fecha_compromiso: string | null;
    pedido: string | null;
    maquina: string | null;
    motivo_pausa: string | null;
};

export type ColumnaTablero = {
    estado: EstadoOrdenProduccion;
    etiqueta: string;
    ordenes: TarjetaTablero[];
};

export type MaquinaTablero = {
    id: number;
    nombre: string;
    estado: 'operativa' | 'en_mantenimiento' | 'fuera_de_servicio' | 'baja';
    estado_etiqueta: string;
    orden_en_proceso: string | null;
};

export type OrdenTaller = OrdenProduccionResumen & {
    operaciones: OperacionCongelada[];
};
