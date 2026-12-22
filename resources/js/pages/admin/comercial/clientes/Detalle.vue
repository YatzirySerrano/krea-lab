<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { edit, index, show } from '@/routes/admin/comercial/clientes';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { show as documentoShow } from '@/routes/admin/finanzas/documentos';
import type { BreadcrumbItem, ColumnaTabla } from '@/types';
import type { DocumentoFila } from '@/types/finanzas';

defineProps<{
    cliente: {
        id: number;
        nombre: string;
        correo: string | null;
        telefono: string | null;
        rfc: string | null;
        razon_social: string | null;
        regimen_fiscal: string | null;
        codigo_postal_fiscal: string | null;
        uso_cfdi: string | null;
        notas: string | null;
        activo: boolean;
        tipo_persona: string;
        con_cuenta: boolean;
        registrado: string | null;
    };
    pedidos: {
        id: number;
        folio: string;
        fecha: string | null;
        estado: string;
        estado_etiqueta: string;
        estado_pago_etiqueta: string;
        total_centavos: number;
    }[];
    documentos: DocumentoFila[];
    saldos: { por_cobrar_centavos: number; anticipos_centavos: number };
    puedeEditar: boolean;
}>();

defineOptions({
    layout: (p: { cliente: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Clientes', href: index() },
            { title: p.cliente.nombre, href: show(p.cliente.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasPedidos: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'estado_pago_etiqueta', titulo: 'Pago', ocultarEnMovil: true },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];

const columnasDocumentos: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Documento' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'vencimiento', titulo: 'Vence', ocultarEnMovil: true },
    { clave: 'saldo_centavos', titulo: 'Saldo', alineacion: 'derecha' },
];
</script>

<template>
    <Head :title="cliente.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="cliente.nombre">
            <template #default>
                <IndicadorEstado
                    :etiqueta="cliente.activo ? 'Activo' : 'Inactivo'"
                    :tono="cliente.activo ? 'exito' : 'neutro'"
                />
            </template>
            <template v-if="puedeEditar" #acciones>
                <Button as-child variant="outline" size="sm">
                    <Link :href="edit(cliente.id)"><Pencil />Editar</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTituloSeccion">Datos</h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Tipo</dt>
                        <dd>{{ cliente.tipo_persona }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Correo</dt>
                        <dd>{{ cliente.correo ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Teléfono</dt>
                        <dd>{{ cliente.telefono ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">RFC</dt>
                        <dd class="font-mono">{{ cliente.rfc ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Cuenta en tienda
                        </dt>
                        <dd>{{ cliente.con_cuenta ? 'Sí' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Registrado
                        </dt>
                        <dd>{{ cliente.registrado ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Por cobrar
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(saldos.por_cobrar_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Anticipos y saldo a favor
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(saldos.anticipos_centavos) }}
                        </dd>
                    </div>
                    <div v-if="cliente.notas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ cliente.notas }}</dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-documentos">
                <h2 id="seccion-documentos" :class="claseTituloSeccion">
                    Saldos abiertos
                </h2>
                <DataTable
                    :columnas="columnasDocumentos"
                    :filas="documentos"
                    etiqueta="Saldos del cliente"
                    titulo-vacio="Sin saldos abiertos"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="documentoShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            fila.concepto
                        }}</span>
                    </template>
                    <template #celda-saldo_centavos="{ fila }">{{
                        formatearCentavos(fila.saldo_centavos)
                    }}</template>
                </DataTable>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-pedidos">
                <h2 id="seccion-pedidos" :class="claseTituloSeccion">
                    Pedidos recientes
                </h2>
                <DataTable
                    :columnas="columnasPedidos"
                    :filas="pedidos"
                    etiqueta="Pedidos del cliente"
                    titulo-vacio="Sin pedidos"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="pedidoShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstado(fila.estado)"
                        />
                    </template>
                    <template #celda-total_centavos="{ fila }">{{
                        formatearCentavos(fila.total_centavos)
                    }}</template>
                </DataTable>
            </section>
        </div>
    </div>
</template>
