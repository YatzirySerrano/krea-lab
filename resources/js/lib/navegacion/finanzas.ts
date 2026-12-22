import {
    ArrowLeftRight,
    Banknote,
    CalendarCheck,
    ChartColumn,
    FileSpreadsheet,
    HandCoins,
    Landmark,
    Scale,
    Waves,
} from '@lucide/vue';
import { tablero } from '@/routes/admin/finanzas';
import { index as cuentasIndex } from '@/routes/admin/finanzas/cuentas';
import { index as documentosIndex } from '@/routes/admin/finanzas/documentos';
import { index as financiamientoIndex } from '@/routes/admin/finanzas/financiamiento';
import { index as pagosIndex } from '@/routes/admin/finanzas/pagos';
import { index as periodosIndex } from '@/routes/admin/finanzas/periodos';
import { flujo, resultados } from '@/routes/admin/finanzas/reportes';
import { index as transferenciasIndex } from '@/routes/admin/finanzas/transferencias';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Finanzas» del ERP. Solo pantallas que existen. */
export const grupoFinanzas: GrupoNavegacion = {
    clave: 'finanzas',
    titulo: 'Finanzas',
    elementos: [
        {
            titulo: 'Tablero financiero',
            href: tablero.url(),
            icono: ChartColumn,
            permiso: 'finanzas.reportes.consultar',
        },
        {
            titulo: 'Por cobrar y por pagar',
            href: documentosIndex.url(),
            icono: FileSpreadsheet,
            permiso: 'finanzas.pagos.consultar',
        },
        {
            titulo: 'Pagos',
            href: pagosIndex.url(),
            icono: Banknote,
            permiso: 'finanzas.pagos.consultar',
        },
        {
            titulo: 'Cuentas',
            href: cuentasIndex.url(),
            icono: Landmark,
            permiso: 'finanzas.cuentas.consultar',
        },
        {
            titulo: 'Transferencias',
            href: transferenciasIndex.url(),
            icono: ArrowLeftRight,
            permiso: 'finanzas.cuentas.consultar',
        },
        {
            titulo: 'Préstamos y capital',
            href: financiamientoIndex.url(),
            icono: HandCoins,
            permiso: 'finanzas.pagos.consultar',
        },
        {
            titulo: 'Estado de resultados',
            href: resultados.url(),
            icono: Scale,
            permiso: 'finanzas.reportes.consultar',
        },
        {
            titulo: 'Flujo de efectivo',
            href: flujo.url(),
            icono: Waves,
            permiso: 'finanzas.reportes.consultar',
        },
        {
            titulo: 'Periodos',
            href: periodosIndex.url(),
            icono: CalendarCheck,
            permiso: 'finanzas.reportes.consultar',
        },
    ],
};
