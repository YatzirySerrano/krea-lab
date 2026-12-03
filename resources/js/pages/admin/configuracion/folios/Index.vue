<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Hash } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index as configuracionIndex } from '@/routes/admin/configuracion';
import { index, update } from '@/routes/admin/configuracion/folios';
import type { ColumnaTabla } from '@/types';
import type { SecuenciaFolioFila } from '@/types/configuracion';

const props = defineProps<{
    secuencias: SecuenciaFolioFila[];
    numeroMaximo: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: configuracionIndex() },
            { title: 'Series de folios', href: index() },
        ],
    },
});

const formatoNumero = new Intl.NumberFormat('es-MX');

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Documento' },
    { clave: 'prefijo', titulo: 'Prefijo', ocultarEnMovil: true },
    {
        clave: 'longitud',
        titulo: 'Longitud',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'siguiente_numero',
        titulo: 'Siguiente número',
        alineacion: 'derecha',
    },
    { clave: 'siguiente_folio', titulo: 'Siguiente folio' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const LONGITUD_MINIMA = 3;
const LONGITUD_MAXIMA = 12;

type DatosSecuencia = {
    prefijo: string;
    longitud: number;
    siguiente_numero: number;
};

const formulario = useForm<DatosSecuencia>({
    prefijo: '',
    longitud: 6,
    siguiente_numero: 1,
});

const editando = ref<SecuenciaFolioFila | null>(null);
const dialogoAbierto = ref(false);

/**
 * Mismo formato que el generador de folios del servidor: prefijo + número con ceros a la izquierda.
 */
function formatearFolio(
    prefijo: string,
    numero: number,
    longitud: number,
): string {
    return `${prefijo}${String(numero).padStart(longitud, '0')}`;
}

const vistaPrevia = computed<string | null>(() => {
    const longitud = Number(formulario.longitud);
    const numero = Number(formulario.siguiente_numero);

    if (
        !Number.isInteger(longitud) ||
        longitud < LONGITUD_MINIMA ||
        longitud > LONGITUD_MAXIMA ||
        !Number.isSafeInteger(numero) ||
        numero < 1
    ) {
        return null;
    }

    return formatearFolio(formulario.prefijo.toUpperCase(), numero, longitud);
});

const numeroMenorAlActual = computed(
    () =>
        editando.value !== null &&
        Number(formulario.siguiente_numero) < editando.value.siguiente_numero,
);

function abrirEdicion(secuencia: SecuenciaFolioFila): void {
    editando.value = secuencia;
    formulario.defaults({
        prefijo: secuencia.prefijo,
        longitud: secuencia.longitud,
        siguiente_numero: secuencia.siguiente_numero,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogoAbierto.value = true;
}

function guardar(): void {
    if (!editando.value) {
        return;
    }

    formulario.submit(update(editando.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    });
}

const maximo = computed(() => props.numeroMaximo);
</script>

<template>
    <Head title="Series de folios" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Series de folios"
            descripcion="Formato y numeración de los folios que el sistema asigna a cada documento."
        />

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="secuencias"
                etiqueta="Series de folios"
            >
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
                </template>
                <template #celda-prefijo="{ fila }">
                    <span v-if="fila.prefijo" class="font-mono text-xs">{{
                        fila.prefijo
                    }}</span>
                    <span v-else class="text-muted-foreground"
                        >Sin prefijo</span
                    >
                </template>
                <template #celda-siguiente_numero="{ fila }">
                    {{ formatoNumero.format(fila.siguiente_numero) }}
                </template>
                <template #celda-siguiente_folio="{ fila }">
                    <span class="font-mono text-xs">{{
                        fila.siguiente_folio
                    }}</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="abrirEdicion(fila)"
                    >
                        Editar
                    </Button>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Hash"
                        titulo="No hay series de folios"
                        descripcion="Las series se crean al instalar los módulos que emiten documentos."
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando?.nombre ?? 'Serie de folios' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El siguiente número solo puede aumentar, para no repetir
                        folios ya emitidos.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-folio"
                    class="grid gap-4 sm:grid-cols-3"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Prefijo"
                        ayuda="A-Z, 0-9 y guiones."
                        :error="formulario.errors.prefijo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.prefijo"
                            name="prefijo"
                            autocomplete="off"
                            maxlength="20"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Longitud"
                        ayuda="Dígitos: 3 a 12."
                        :error="formulario.errors.longitud"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.longitud"
                            name="longitud"
                            type="number"
                            :min="LONGITUD_MINIMA"
                            :max="LONGITUD_MAXIMA"
                            step="1"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Siguiente número"
                        :ayuda="
                            editando
                                ? `Mínimo ${formatoNumero.format(editando.siguiente_numero)}.`
                                : undefined
                        "
                        :error="formulario.errors.siguiente_numero"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.siguiente_numero"
                            name="siguiente_numero"
                            type="number"
                            :min="editando?.siguiente_numero ?? 1"
                            :max="maximo"
                            step="1"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>

                    <div
                        class="flex items-baseline justify-between gap-3 rounded-md border bg-surface-sunken px-3 py-2 sm:col-span-3"
                        aria-live="polite"
                    >
                        <span class="text-xs text-muted-foreground"
                            >Siguiente folio</span
                        >
                        <span
                            v-if="vistaPrevia"
                            class="font-mono text-sm font-medium text-foreground"
                            data-test="vista-previa-folio"
                            >{{ vistaPrevia }}</span
                        >
                        <span v-else class="text-xs text-muted-foreground"
                            >Completa los campos para ver el folio</span
                        >
                    </div>

                    <Aviso
                        v-if="numeroMenorAlActual"
                        tono="peligro"
                        class="sm:col-span-3"
                    >
                        El número no puede ser menor que el actual: se
                        repetirían folios ya emitidos.
                    </Aviso>
                    <Aviso
                        v-else-if="formulario.isDirty"
                        tono="advertencia"
                        class="sm:col-span-3"
                    >
                        Los folios ya emitidos no cambian. Verifica que el nuevo
                        formato no coincida con folios anteriores.
                    </Aviso>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogoAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-folio"
                        size="sm"
                        :disabled="
                            formulario.processing ||
                            !formulario.isDirty ||
                            numeroMenorAlActual
                        "
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar cambios
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
