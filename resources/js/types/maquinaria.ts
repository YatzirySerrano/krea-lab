import type { OpcionSelector } from './admin';

export type EstadoMaquina =
    | 'operativa'
    | 'en_mantenimiento'
    | 'fuera_de_servicio'
    | 'baja';

export type EstadoMantenimiento =
    | 'programado'
    | 'en_proceso'
    | 'completado'
    | 'cancelado';

export type TipoMantenimiento = 'preventivo' | 'correctivo';

export type EstadoAlertaMantenimiento = 'abierta' | 'atendida' | 'descartada';

export type MaquinaFila = {
    id: number;
    codigo: string;
    nombre: string;
    tipo: string;
    marca_modelo: string | null;
    estado: EstadoMaquina;
    estado_etiqueta: string;
    horometro_horas: string;
    responsable: string | null;
    alertas_abiertas: number;
};

export type MaquinaDatos = {
    id: number;
    codigo: string;
    nombre: string;
    tipo_maquina_id: number;
    marca: string | null;
    modelo: string | null;
    numero_serie: string | null;
    fecha_adquisicion: string | null;
    garantia_hasta: string | null;
    almacen_id: number | null;
    ubicacion: string | null;
    usuario_id: number | null;
    /** Empleado operador responsable (catálogo de personal). */
    empleado_id: number | null;
    estado: EstadoMaquina;
    horometro_inicial_horas: string;
    horometro_horas: string;
    vida_util_horas: string | null;
    potencia_watts: string | null;
    factor_uso_potencia: string;
    notas: string | null;
    /** Solo con permiso de administrar máquinas o de costos; de lo contrario null. */
    costo_adquisicion_centavos: number | null;
    valor_residual_centavos: number | null;
    costo_operativo_centavos_por_hora: string | null;
};

export type MaquinaDetalle = MaquinaDatos & {
    tipo: string;
    almacen: string | null;
    responsable: string | null;
    empleado_responsable: string | null;
    estado_etiqueta: string;
    disponible: boolean;
    garantia_vigente: boolean | null;
    depreciacion_por_hora: string | null;
};

export type UsoMaquina = {
    id: number;
    inicio: string | null;
    fin: string | null;
    minutos: string;
    fuente: string;
    notas: string | null;
    registrado_por: string | null;
    anulado: boolean;
    motivo_anulacion: string | null;
};

export type MantenimientoFila = {
    id: number;
    maquina_id: number;
    maquina: string | null;
    tipo: TipoMantenimiento;
    tipo_etiqueta: string;
    estado: EstadoMantenimiento;
    estado_etiqueta: string;
    es_incidencia: boolean;
    titulo: string;
    descripcion: string | null;
    programado_para: string | null;
    inicio: string | null;
    fin: string | null;
    horometro_horas: string | null;
    proveedor_servicio: string | null;
    refacciones_usadas: string | null;
    notas: string | null;
    motivo_cancelacion: string | null;
    costo_refacciones_centavos: number | null;
    costo_servicio_centavos: number | null;
    /** El costo de servicio ya generó su documento por pagar en finanzas. */
    tiene_cuenta_por_pagar: boolean;
};

export type PlanMantenimiento = {
    id: number;
    descripcion: string;
    cada_horas: string | null;
    cada_dias: number | null;
    aviso_anticipado_porcentaje: string;
    activo: boolean;
    horas_desde_ultimo: string;
    fecha_base: string;
    proxima_fecha: string | null;
    proximas_horas: string | null;
};

export type AlertaAbierta = {
    id: number;
    plan_mantenimiento_id: number;
    mensaje: string;
    motivo: string;
    generada_en: string | null;
};

export type AlertaFila = {
    id: number;
    maquina_id: number;
    maquina: string;
    plan_mantenimiento_id: number;
    plan: string;
    motivo: string;
    mensaje: string;
    estado: EstadoAlertaMantenimiento;
    estado_etiqueta: string;
    generada_en: string | null;
    atendida_en: string | null;
    atendida_por: string | null;
};

export type DocumentoMaquina = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    nombre: string;
    nombre_original: string;
    tamano_bytes: number;
    fecha: string | null;
    puede_descargar: boolean;
};

export type RefaccionMaquina = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    nombre: string;
    numero_parte: string | null;
    articulo_inventario_id: number | null;
    articulo: string | null;
    notas: string | null;
    activo: boolean;
};

export type TipoMaquinaFila = {
    id: number;
    clave: string;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    maquinas: number;
};

export type EventoCalendario = {
    id: number;
    fecha: string | null;
    titulo: string;
    maquina: string;
    maquina_id: number;
    estado: EstadoMantenimiento;
    tipo: TipoMantenimiento;
};

export type OpcionesFormularioMaquina = {
    tipos: OpcionSelector[];
    almacenes: OpcionSelector[];
    responsables: OpcionSelector[];
    empleados: OpcionSelector[];
};
