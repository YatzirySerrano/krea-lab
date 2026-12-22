<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseImporte,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { edit, index, show } from '@/routes/admin/finanzas/cuentas';
import type { BreadcrumbItem, ColumnaTabla, Paginador } from '@/types';

type Movimiento = {
    id: number;
    fecha: string | null;
    tipo: string;
    tipo_etiqueta: string;
    categoria: string;
    origen: string;
    monto_centavos: number;
    es_reversa: boolean;
};

defineProps<{
    cuenta: {
        id: number;
        nombre: string;
        tipo: string;
        banco: string | null;
        ultimos_digitos: string | null;
        activa: boolean;
        saldo_inicial_centavos: number;
        fecha_saldo_inicial: string;
        saldo_centavos: number;
    };
    movimientos: Paginador<Movimiento>;
    puedeAdministrar: boolean;
}>();

defineOptions({
    layout: (p: { cuenta: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Cuentas', href: index() },
            { title: p.cuenta.nombre, href: show(p.cuenta.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnas: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo_etiqueta', titulo: 'Movimiento' },
    { clave: 'categoria', titulo: 'Categoría', ocultarEnMovil: true },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];
</script>

<template>
    <Head :title="cuenta.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="cuenta.nombre"
            :descripcion="`${cuenta.tipo}${cuenta.banco ? ` · ${cuenta.banco}` : ''}${cuenta.activa ? '' : ' · inactiva'}`"
        >
            <template v-if="puedeAdministrar" #acciones>
                <Button as-child variant="outline" size="sm">
                    <Link :href="edit(cuenta.id)"><Pencil />Editar</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <dl class="grid gap-x-6 gap-y-3 text-compacto sm:grid-cols-3">
                <div>
                    <dt class="text-xs text-muted-foreground">
                        Saldo inicial al {{ cuenta.fecha_saldo_inicial }}
                    </dt>
                    <dd data-numerico>
                        {{ formatearCentavos(cuenta.saldo_inicial_centavos) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Saldo actual</dt>
                    <dd
                        data-numerico
                        class="text-base font-medium"
                        :class="claseImporte(cuenta.saldo_centavos)"
                    >
                        {{ formatearCentavos(cuenta.saldo_centavos) }}
                    </dd>
                </div>
            </dl>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-movimientos"
            >
                <h2 id="seccion-movimientos" :class="claseTituloSeccion">
                    Movimientos
                </h2>
                <DataTable
                    :columnas="columnas"
                    :filas="movimientos.data"
                    etiqueta="Movimientos de la cuenta"
                    titulo-vacio="Sin movimientos"
                >
                    <template #celda-tipo_etiqueta="{ fila }">
                        {{ fila.tipo_etiqueta }}
                        <span
                            v-if="fila.es_reversa"
                            class="text-xs text-muted-foreground"
                            >(reversa)</span
                        >
                    </template>
                    <template #celda-monto_centavos="{ fila }">
                        <span
                            data-numerico
                            :class="claseImporte(fila.monto_centavos)"
                            >{{ formatearCentavos(fila.monto_centavos) }}</span
                        >
                    </template>
                </DataTable>
            </section>
            <Paginacion :paginador="movimientos" />
        </div>
    </div>
</template>
