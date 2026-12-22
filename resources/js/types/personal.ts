/**
 * Tipos de las pantallas de personal. Importes en centavos enteros. Las fechas DATE llegan como `Y-m-d`
 * (para formularios) o `d/m/Y` (para lectura), según el campo; las horas, en la zona comercial.
 */
import type { OpcionSelector } from '@/types';

export type EstadoEmpleado = 'activo' | 'baja';

export type EstadoSolicitudAusencia =
    | 'solicitada'
    | 'aprobada'
    | 'rechazada'
    | 'cancelada';

export type EstadoActividad =
    | 'pendiente'
    | 'en_proceso'
    | 'completada'
    | 'cancelada';

export type ResumenEmpleado = {
    id: number;
    numero_empleado: string;
    nombre: string;
};

export type EmpleadoFila = {
    id: number;
    numero_empleado: string;
    nombre: string;
    correo_laboral: string | null;
    telefono_laboral: string | null;
    departamento: string | null;
    puesto: string | null;
    jefe: string | null;
    tiene_cuenta: boolean;
    fecha_ingreso: string;
    estado: EstadoEmpleado;
    estado_etiqueta: string;
};

export type DiaHorario = { dia: number; entrada: string; salida: string };

export type EmpleadoDatos = {
    id: number;
    numero_empleado: string;
    nombres: string;
    apellidos: string;
    nombre: string;
    correo_laboral: string | null;
    telefono_laboral: string | null;
    usuario_id: number | null;
    usuario: {
        id: number;
        nombre: string;
        correo: string;
        activo: boolean;
    } | null;
    departamento_id: number | null;
    departamento: string | null;
    puesto_id: number | null;
    puesto: string | null;
    jefe_id: number | null;
    jefe: ResumenEmpleado | null;
    horario_trabajo_id: number | null;
    horario: {
        id: number;
        nombre: string;
        dias: DiaHorario[];
        minutos_tolerancia: number;
    } | null;
    fecha_ingreso: string;
    fecha_baja: string | null;
    motivo_baja: string | null;
    estado: EstadoEmpleado;
    estado_etiqueta: string;
};

/** Solo presente con `personal.datos_sensibles.consultar`. */
export type DatosSensiblesEmpleado = {
    curp: string | null;
    rfc: string | null;
    nss: string | null;
    fecha_nacimiento: string | null;
    domicilio: string | null;
    contacto_emergencia_nombre: string | null;
    contacto_emergencia_telefono: string | null;
    contacto_emergencia_parentesco: string | null;
};

export type ContratoEmpleado = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    fecha_inicio: string;
    fecha_fin: string | null;
    notas: string | null;
    tiene_archivo: boolean;
    archivo_nombre: string | null;
};

export type DocumentoEmpleado = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    titulo: string;
    nombre_original: string;
    tamano_bytes: number;
    notas: string | null;
    subido_por: string | null;
    fecha: string | null;
};

export type RegistroAsistencia = {
    id: number;
    fecha: string;
    entrada: string;
    salida: string | null;
    entrada_local: string;
    salida_local: string | null;
    minutos: number | null;
    origen: 'manual' | 'correccion';
    origen_etiqueta: string;
    notas: string | null;
    empleado: ResumenEmpleado | null;
};

export type SolicitudAusencia = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    fecha_inicio: string;
    fecha_fin: string;
    dias: number;
    motivo: string | null;
    estado: EstadoSolicitudAusencia;
    estado_etiqueta: string;
    aprobador: string | null;
    resuelta_en: string | null;
    comentario_resolucion: string | null;
    empleado: ResumenEmpleado | null;
    acciones: { aprobar: boolean; rechazar: boolean; cancelar: boolean };
};

export type AusenciaCalendario = {
    id: number;
    empleado: string;
    tipo_etiqueta: string;
    estado: EstadoSolicitudAusencia;
    fecha_inicio: string;
    fecha_fin: string;
};

export type IncidenciaEmpleado = {
    id: number;
    tipo: string;
    fecha: string;
    descripcion: string | null;
    registrada_por: string | null;
};

export type ActividadEmpleado = {
    id: number;
    titulo: string;
    descripcion: string | null;
    estado: EstadoActividad;
    estado_etiqueta: string;
    fecha: string;
    fecha_limite: string | null;
    completada_en: string | null;
};

/** Solo presente con `personal.compensaciones.consultar`. */
export type CompensacionEmpleado = {
    id: number;
    sueldo_base_centavos: number;
    periodicidad: string;
    periodicidad_etiqueta: string;
    vigente_desde: string;
    vigente_hasta: string | null;
    motivo: string | null;
    registrada_por: string | null;
};

export type RegistroAuditoriaEmpleado = {
    id: number;
    fecha: string | null;
    usuario: string | null;
    accion: string;
    descripcion: string | null;
    motivo: string | null;
};

export type PermisosFichaEmpleado = {
    editar: boolean;
    darBaja: boolean;
    reactivar: boolean;
    verDatosSensibles: boolean;
    verDocumentos: boolean;
    gestionarDocumentos: boolean;
    gestionarContratos: boolean;
    verCompensaciones: boolean;
    gestionarCompensaciones: boolean;
    gestionarIncidencias: boolean;
    gestionarActividades: boolean;
    verAsistencia: boolean;
    verAusencias: boolean;
    solicitarAusencia: boolean;
    verAuditoria: boolean;
    desactivarUsuario: boolean;
};

export type OpcionesFichaEmpleado = {
    tiposContrato: OpcionSelector[];
    tiposDocumento: OpcionSelector[];
    periodicidades: OpcionSelector[];
    tiposAusencia: OpcionSelector[];
    estadosActividad: OpcionSelector[];
    tiposIncidencia: OpcionSelector[];
    extensionesArchivo: string[];
};

export type DepartamentoCatalogo = {
    id: number;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    empleados: number;
    puestos: number;
};

export type PuestoCatalogo = {
    id: number;
    nombre: string;
    descripcion: string | null;
    departamento_id: number | null;
    departamento: string | null;
    activo: boolean;
    empleados: number;
};

export type HorarioCatalogo = {
    id: number;
    nombre: string;
    descripcion: string | null;
    dias: DiaHorario[];
    resumen: string;
    minutos_tolerancia: number;
    activo: boolean;
    empleados: number;
};

export type TipoIncidenciaCatalogo = {
    id: number;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    incidencias: number;
};
