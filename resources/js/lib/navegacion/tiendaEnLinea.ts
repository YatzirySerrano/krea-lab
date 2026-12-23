import {
    Boxes,
    CreditCard,
    KeyRound,
    PackageCheck,
    Truck,
    Webhook,
} from '@lucide/vue';
import { index as carritosIndex } from '@/routes/admin/tienda/carritos';
import { index as enviosIndex } from '@/routes/admin/tienda/envios';
import { index as eventosIndex } from '@/routes/admin/tienda/eventos';
import { index as intentosIndex } from '@/routes/admin/tienda/intentos';
import { index as metodosEnvioIndex } from '@/routes/admin/tienda/metodos-envio';
import { edit as pasarelaEdit } from '@/routes/admin/tienda/pasarela';
import type { ElementoNavegacion } from './tipos';

/** Tienda en línea (pasarela, envíos, carritos): se agregan al grupo «Tienda». Solo pantallas que existen. */
export const elementosTiendaEnLinea: ElementoNavegacion[] = [
    {
        titulo: 'Envíos',
        href: enviosIndex.url(),
        icono: PackageCheck,
        permiso: 'tienda.envios.consultar',
    },
    {
        titulo: 'Métodos de envío',
        href: metodosEnvioIndex.url(),
        icono: Truck,
        permiso: 'tienda.envios.consultar',
    },
    {
        titulo: 'Carritos y reservas',
        href: carritosIndex.url(),
        icono: Boxes,
        permiso: 'tienda.carritos.consultar',
    },
    {
        titulo: 'Pagos en línea',
        href: intentosIndex.url(),
        icono: CreditCard,
        permiso: 'tienda.pasarela.consultar',
    },
    {
        titulo: 'Eventos de la pasarela',
        href: eventosIndex.url(),
        icono: Webhook,
        permiso: 'tienda.eventos_pasarela.consultar',
    },
    {
        titulo: 'Pasarela de pagos',
        href: pasarelaEdit.url(),
        icono: KeyRound,
        permiso: 'tienda.pasarela.consultar',
    },
];
