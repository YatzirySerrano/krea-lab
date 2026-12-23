<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Store } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { claseInput } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { index, store, update } from '@/routes/admin/punto-venta/cajas';
import { show as sesionShow } from '@/routes/admin/punto-venta/sesiones';
import type { ColumnaTabla, OpcionSelector } from '@/types';

type CajaFila = {
    id: number;
    nombre: string;
    clave: string;
    almacen_id: number;
    almacen: string;
    cuenta_efectivo_id: number;
    cuenta_efectivo: string;
    cuenta_tarjeta_id: number | null;
    cuenta_tarjeta: string | null;
    cuenta_transferencia_id: number | null;
    cuenta_transferencia: string | null;
    activa: boolean;
    sesion_abierta: { id: number; folio: string; cajero: string } | null;
};

defineProps<{
    cajas: CajaFila[];
    almacenes: OpcionSelector[];
    cuentasEfectivo: OpcionSelector[];
    cuentasBancarias: OpcionSelector[];
    puedeAdministrar: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Cajas', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Caja' },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'cuentas', titulo: 'Cuentas' },
    { clave: 'sesion', titulo: 'Sesión abierta', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

const dialogo = ref(false);
const editando = ref<CajaFila | null>(null);
const formulario = useForm({
    nombre: '',
    clave: '',
    almacen_id: '',
    cuenta_efectivo_id: '',
    cuenta_tarjeta_id: '',
    cuenta_transferencia_id: '',
    activa: true,
});

function abrir(caja: CajaFila | null): void {
    editando.value = caja;
    formulario.clearErrors();
    formulario.nombre = caja?.nombre ?? '';
    formulario.clave = caja?.clave ?? '';
    formulario.almacen_id = caja ? String(caja.almacen_id) : '';
    formulario.cuenta_efectivo_id = caja ? String(caja.cuenta_efectivo_id) : '';
    formulario.cuenta_tarjeta_id = caja?.cuenta_tarjeta_id
        ? String(caja.cuenta_tarjeta_id)
        : '';
    formulario.cuenta_transferencia_id = caja?.cuenta_transferencia_id
        ? String(caja.cuenta_transferencia_id)
        : '';
    formulario.activa = caja?.activa ?? true;
    dialogo.value = true;
}

function guardar(): void {
    formulario.submit(editando.value ? update(editando.value.id) : store(), {
        preserveScroll: true,
        onSuccess: () => (dialogo.value = false),
    });
}
</script>

<template>
    <Head title="Cajas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Cajas"
            descripcion="Cada caja tiene su propia cuenta de efectivo y descarga inventario de su almacén. Tarjeta y transferencia se depositan en las cuentas indicadas."
        >
            <template v-if="puedeAdministrar" #acciones>
                <Button type="button" size="sm" @click="abrir(null)"
                    ><Plus />Nueva caja</Button
                >
            </template>
        </PageHeader>

        <div class="px-0 md:px-6">
            <DataTable :columnas="columnas" :filas="cajas" etiqueta="Cajas">
                <template #celda-nombre="{ fila }">
                    {{ fila.nombre }}
                    <span
                        class="block font-mono text-xs text-muted-foreground"
                        >{{ fila.clave }}</span
                    >
                </template>
                <template #celda-cuentas="{ fila }">
                    <span class="block"
                        >Efectivo: {{ fila.cuenta_efectivo }}</span
                    >
                    <span class="block text-xs text-muted-foreground">
                        Tarjeta: {{ fila.cuenta_tarjeta ?? 'no acepta' }} ·
                        Transferencia:
                        {{ fila.cuenta_transferencia ?? 'no acepta' }}
                    </span>
                </template>
                <template #celda-sesion="{ fila }">
                    <Link
                        v-if="fila.sesion_abierta"
                        :href="sesionShow(fila.sesion_abierta.id)"
                        class="font-mono underline-offset-2 hover:underline"
                        >{{ fila.sesion_abierta.folio }}</Link
                    >
                    <span
                        v-if="fila.sesion_abierta"
                        class="block text-xs text-muted-foreground"
                        >{{ fila.sesion_abierta.cajero }}</span
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activa ? 'Activa' : 'Inactiva'"
                        :tono="fila.activa ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeAdministrar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="abrir(fila)"
                        >Editar</Button
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Store"
                        titulo="Sin cajas"
                        descripcion="Crea primero una cuenta financiera de tipo caja en Finanzas."
                    />
                </template>
            </DataTable>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogo"
            :titulo="editando ? `Editar ${editando.nombre}` : 'Nueva caja'"
            :descripcion="
                editando?.sesion_abierta
                    ? 'Con una sesión abierta solo puedes cambiar el nombre.'
                    : undefined
            "
            texto-confirmar="Guardar"
            :procesando="formulario.processing"
            @confirmar="guardar"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Nombre"
                    :error="formulario.errors.nombre"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.nombre"
                        maxlength="80"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Clave"
                    :error="formulario.errors.clave"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.clave"
                        maxlength="30"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'font-mono']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén"
                    :error="formulario.errors.almacen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.almacen_id"
                        :opciones="almacenes"
                        etiqueta="Almacén"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta de efectivo"
                    :error="formulario.errors.cuenta_efectivo_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_efectivo_id"
                        :opciones="cuentasEfectivo"
                        etiqueta="Cuenta de efectivo"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta para tarjeta"
                    :error="formulario.errors.cuenta_tarjeta_id"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_tarjeta_id"
                        :opciones="cuentasBancarias"
                        etiqueta="Cuenta para tarjeta"
                        texto-todos="No acepta tarjeta"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta para transferencia"
                    :error="formulario.errors.cuenta_transferencia_id"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_transferencia_id"
                        :opciones="cuentasBancarias"
                        etiqueta="Cuenta para transferencia"
                        texto-todos="No acepta transferencia"
                    />
                </CampoFormulario>
                <label class="flex items-center gap-2 text-compacto">
                    <Switch v-model="formulario.activa" />
                    Activa
                </label>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
