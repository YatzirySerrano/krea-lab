import type { Medio } from '@/types/contenido';

/** Tipos de la compra en línea (carrito, checkout, pago y portal). Importes en centavos. */

export type EstadoEtiquetado = { valor: string; etiqueta: string };

export type LineaCarritoPublica = {
    id: number;
    varianteId: number;
    producto: string;
    variante: string | null;
    sku: string | null;
    url: string | null;
    medio: Medio | null;
    cantidad: number;
    maximo: number;
    precioUnitarioCentavos: number | null;
    totalCentavos: number | null;
    /** Descuento por promociones de la línea (ya restado del total del carrito, no de `totalCentavos`). */
    descuentoCentavos: number;
    personalizacion: { etiqueta: string; valor: string }[];
    error: string | null;
};

export type PromocionAplicada = {
    nombre: string;
    descuentoCentavos: number;
    codigoCupon: string | null;
};

export type CuponCarrito = {
    codigo: string;
    aplicado: boolean;
    mensaje: string | null;
};

export type ResumenCarritoPublico = {
    lineas: LineaCarritoPublica[];
    /** Σ importes de lista de las líneas, antes de promociones. */
    subtotalCentavos: number;
    descuentoCentavos: number;
    /** Con promociones aplicadas. */
    totalCentavos: number;
    impuestoCentavos: number;
    cantidad: number;
    promociones: PromocionAplicada[];
    cupon: CuponCarrito | null;
};

export type OpcionEnvioPublica = {
    id: number;
    nombre: string;
    tipo: 'paqueteria' | 'recoger_en_tienda';
    descripcion: string | null;
    instrucciones: string | null;
    requiereDireccion: boolean;
    costoCentavos: number;
    gratis: boolean;
    diasEntregaMinimo: number | null;
    diasEntregaMaximo: number | null;
};

export type DireccionGuardada = {
    id: number;
    etiqueta: string | null;
    destinatario: string;
    resumen: string;
    codigoPostal: string;
    predeterminada: boolean;
};

export type EnlaceLegal = { titulo: string; url: string } | null;

export type EnvioPedidoCliente = {
    metodo: string;
    tipo: string;
    costoCentavos: number;
    gratis: boolean;
    estado: EstadoEtiquetado;
    paqueteria: string | null;
    numeroGuia: string | null;
    urlRastreo: string | null;
    diasEntregaMinimo: number | null;
    diasEntregaMaximo: number | null;
    enviadoEn: string | null;
    entregadoEn: string | null;
};

export type ReferenciaPago = Record<string, string | null>;

export type IntentoPagoCliente = {
    id: number;
    metodo: EstadoEtiquetado;
    estado: EstadoEtiquetado;
    montoCentavos: number;
    fecha: string | null;
    confirmadoEn: string | null;
    venceEn: string | null;
    referencia: ReferenciaPago | null;
    simulado: boolean;
    pedidoFolio: string | null;
    url: string;
};

export type PedidoResumenCliente = {
    id: number;
    folio: string;
    fecha: string | null;
    estado: EstadoEtiquetado;
    estadoPago: EstadoEtiquetado;
    estadoFabricacion: EstadoEtiquetado;
    estadoEntrega: EstadoEtiquetado;
    envio: EnvioPedidoCliente | null;
    totalCentavos: number;
    url: string;
};

export type PedidoDetalleCliente = PedidoResumenCliente & {
    lineas: {
        id: number;
        concepto: string;
        descripcion: string;
        sku: string | null;
        cantidad: string;
        precioCentavos: number;
        totalCentavos: number;
        personalizacion: { etiqueta: string; valor: string }[];
    }[];
    subtotalCentavos: number;
    impuestoCentavos: number;
    descuentoCentavos: number;
    direccion: Record<string, string | null> | null;
    contacto: { nombre?: string; correo?: string; telefono?: string } | null;
    notas: string | null;
    pagos: IntentoPagoCliente[];
    historial: { id: number; descripcion: string; fecha: string | null }[];
};

export type ConfiguracionTarjeta =
    | {
          simulada: true;
          tokens: { valor: string; etiqueta: string }[];
      }
    | {
          simulada: false;
          merchantId: string | null;
          llavePublica: string | null;
          sandbox: boolean;
          script: string;
          scriptAntifraude: string;
      };

/** Paginador de Laravel tal como llega serializado. */
export type Paginado<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};
