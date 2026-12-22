<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import { claseSelect } from '@/components/personal/formato';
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
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/admin/personal/ausencias';
import type { OpcionSelector } from '@/types';

const props = defineProps<{
    tipos: OpcionSelector[];
    /** Empleado fijo (desde la ficha); si es nulo se elige de `empleados`. */
    empleadoId?: number | null;
    empleados?: OpcionSelector[];
}>();

const abierto = defineModel<boolean>('open', { default: false });

const formulario = useForm({
    empleado_id: '',
    tipo: 'vacaciones',
    fecha_inicio: '',
    fecha_fin: '',
    motivo: '',
});

watch(abierto, (valor) => {
    if (valor) {
        formulario.reset();
        formulario.clearErrors();
        formulario.empleado_id = props.empleadoId
            ? String(props.empleadoId)
            : '';
    }
});

/** Días naturales del periodo (vista previa; el servidor calcula el valor definitivo). */
const dias = computed(() => {
    if (formulario.fecha_inicio === '' || formulario.fecha_fin === '') {
        return null;
    }

    const inicio = Date.parse(`${formulario.fecha_inicio}T00:00:00Z`);
    const fin = Date.parse(`${formulario.fecha_fin}T00:00:00Z`);

    return Number.isNaN(inicio) || Number.isNaN(fin) || fin < inicio
        ? null
        : Math.round((fin - inicio) / 86_400_000) + 1;
});

function guardar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="gap-5 sm:max-w-lg">
            <DialogHeader class="gap-1.5">
                <DialogTitle class="text-base"
                    >Registrar solicitud de ausencia</DialogTitle
                >
                <DialogDescription class="text-compacto">
                    Queda pendiente hasta que la apruebe alguien con permiso.
                    Los días se cuentan como días naturales.
                </DialogDescription>
            </DialogHeader>
            <form
                id="formulario-ausencia"
                class="grid gap-4 sm:grid-cols-2"
                novalidate
                @submit.prevent="guardar"
            >
                <CampoFormulario
                    v-if="!empleadoId"
                    v-slot="{ id }"
                    etiqueta="Empleado"
                    :error="formulario.errors.empleado_id"
                    requerido
                    class="sm:col-span-2"
                >
                    <select
                        :id="id"
                        v-model="formulario.empleado_id"
                        :class="claseSelect"
                    >
                        <option value="" disabled>Selecciona…</option>
                        <option
                            v-for="opcion in empleados ?? []"
                            :key="opcion.valor"
                            :value="opcion.valor"
                        >
                            {{ opcion.etiqueta }}
                        </option>
                    </select>
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Tipo"
                    :error="formulario.errors.tipo"
                    requerido
                    class="sm:col-span-2"
                >
                    <select
                        :id="id"
                        v-model="formulario.tipo"
                        :class="claseSelect"
                    >
                        <option
                            v-for="opcion in tipos"
                            :key="opcion.valor"
                            :value="opcion.valor"
                        >
                            {{ opcion.etiqueta }}
                        </option>
                    </select>
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Desde"
                    :error="formulario.errors.fecha_inicio"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.fecha_inicio"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Hasta"
                    :error="formulario.errors.fecha_fin"
                    :ayuda="
                        dias !== null ? `${dias} días naturales` : undefined
                    "
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.fecha_fin"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Motivo"
                    :error="formulario.errors.motivo"
                    opcional
                    class="sm:col-span-2"
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.motivo"
                        rows="2"
                        maxlength="1000"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="md:text-compacto"
                    />
                </CampoFormulario>
            </form>
            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="formulario.processing"
                    @click="abierto = false"
                    >Cancelar</Button
                >
                <Button
                    type="submit"
                    form="formulario-ausencia"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Registrar solicitud
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
