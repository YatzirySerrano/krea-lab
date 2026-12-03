<script setup lang="ts">
import { computed, useId } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

const props = withDefaults(
    defineProps<{
        etiqueta: string;
        id?: string;
        error?: string;
        ayuda?: string;
        requerido?: boolean;
        opcional?: boolean;
    }>(),
    {
        requerido: false,
        opcional: false,
    },
);

defineSlots<{
    default: (props: {
        id: string;
        invalido: boolean;
        describedBy: string | undefined;
    }) => unknown;
}>();

const idGenerado = useId();
const idCampo = computed(() => props.id ?? `campo-${idGenerado}`);
const idAyuda = computed(() => `${idCampo.value}-ayuda`);
const idError = computed(() => `${idCampo.value}-error`);
const invalido = computed(() => Boolean(props.error));
const describedBy = computed(() => {
    const ids = [
        props.ayuda ? idAyuda.value : null,
        invalido.value ? idError.value : null,
    ].filter((valor): valor is string => valor !== null);

    return ids.length > 0 ? ids.join(' ') : undefined;
});
</script>

<template>
    <div class="grid gap-1.5">
        <Label :for="idCampo" class="text-compacto">
            {{ etiqueta }}
            <span v-if="requerido" class="text-danger" aria-hidden="true"
                >*</span
            >
            <span
                v-else-if="opcional"
                class="text-2xs font-normal text-muted-foreground"
                >(opcional)</span
            >
        </Label>
        <slot :id="idCampo" :invalido="invalido" :described-by="describedBy" />
        <p v-if="ayuda" :id="idAyuda" class="text-xs text-muted-foreground">
            {{ ayuda }}
        </p>
        <InputError :id="idError" :message="error" />
    </div>
</template>
