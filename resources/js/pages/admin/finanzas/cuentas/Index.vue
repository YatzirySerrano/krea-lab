<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Landmark, Plus } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseImporte } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/finanzas/cuentas';
import type { ColumnaTabla } from '@/types';

type CuentaFila = {
    id: number;
    nombre: string;
    tipo: string;
    banco: string | null;
    ultimos_digitos: string | null;
    activa: boolean;
    saldo_centavos: number;
};

defineProps<{ cuentas: CuentaFila[]; puedeAdministrar: boolean }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Cuentas', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Cuenta' },
    { clave: 'tipo', titulo: 'Tipo' },
    { clave: 'banco', titulo: 'Banco', ocultarEnMovil: true },
    { clave: 'activa', titulo: 'Estado', ocultarEnMovil: true },
    { clave: 'saldo_centavos', titulo: 'Saldo', alineacion: 'derecha' },
];
</script>

<template>
    <Head title="Cuentas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Cuentas"
            descripcion="Caja, bancos y saldo en la pasarela. Saldo = saldo inicial + movimientos registrados."
        >
            <template v-if="puedeAdministrar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Nueva cuenta</Link>
                </Button>
            </template>
        </PageHeader>
        <div class="px-0 md:px-6">
            <DataTable :columnas="columnas" :filas="cuentas" etiqueta="Cuentas">
                <template #celda-nombre="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-medium hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                    <span
                        v-if="fila.ultimos_digitos"
                        class="ml-1 font-mono text-xs text-muted-foreground"
                        >···{{ fila.ultimos_digitos }}</span
                    >
                </template>
                <template #celda-banco="{ fila }">{{
                    fila.banco ?? '—'
                }}</template>
                <template #celda-activa="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activa ? 'Activa' : 'Inactiva'"
                        :tono="fila.activa ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-saldo_centavos="{ fila }">
                    <span
                        data-numerico
                        :class="claseImporte(fila.saldo_centavos)"
                        >{{ formatearCentavos(fila.saldo_centavos) }}</span
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Landmark"
                        titulo="Aún no hay cuentas"
                        descripcion="Registra la caja y las cuentas bancarias del negocio."
                    />
                </template>
            </DataTable>
        </div>
    </div>
</template>
