<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import { Textarea } from '@/components/ui/textarea';
import type { RouteDefinition } from '@/wayfinder';

/**
 * Acción con motivo obligatorio (cancelar con reversa, reabrir periodo). El servidor vuelve a autorizar.
 */
const props = withDefaults(
    defineProps<{
        ruta: RouteDefinition<'post'>;
        titulo: string;
        descripcion?: string;
        textoConfirmar: string;
        tono?: 'neutro' | 'peligro';
    }>(),
    { descripcion: undefined, tono: 'peligro' },
);

const abierto = defineModel<boolean>('open', { default: false });
const formulario = useForm({ motivo: '' });

watch(abierto, (valor) => {
    if (valor) {
        formulario.reset();
        formulario.clearErrors();
    }
});

function confirmar(): void {
    formulario.submit(props.ruta, {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
        },
    });
}

function errorGeneral(): string | undefined {
    const errores = formulario.errors as Record<string, string | undefined>;

    return Object.entries(errores).find(
        ([clave, valor]) => clave !== 'motivo' && valor,
    )?.[1];
}
</script>

<template>
    <DialogoConfirmacion
        v-model:open="abierto"
        :titulo="titulo"
        :descripcion="descripcion"
        :texto-confirmar="textoConfirmar"
        texto-cancelar="Volver"
        :tono="tono"
        :procesando="formulario.processing"
        @confirmar="confirmar"
    >
        <CampoFormulario
            v-slot="{ id, invalido, describedBy }"
            etiqueta="Motivo"
            :error="formulario.errors.motivo"
            requerido
        >
            <Textarea
                :id="id"
                v-model="formulario.motivo"
                rows="3"
                maxlength="500"
                :aria-invalid="invalido || undefined"
                :aria-describedby="describedBy"
                class="md:text-compacto"
            />
        </CampoFormulario>
        <p v-if="errorGeneral()" class="text-xs text-danger-foreground">
            {{ errorGeneral() }}
        </p>
    </DialogoConfirmacion>
</template>
