<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

/**
 * Aceptar o rechazar una cotización (portal con sesión o enlace firmado). El servidor registra fecha, IP y
 * navegador de la respuesta.
 */
const props = defineProps<{
    urlAceptar: string;
    urlRechazar: string;
}>();

const rechazando = ref(false);
const formulario = useForm({ motivo: '' });

function aceptar(): void {
    formulario
        .transform(() => ({}))
        .post(props.urlAceptar, { preserveScroll: true });
}

function rechazar(): void {
    formulario
        .transform((datos) => datos)
        .post(props.urlRechazar, { preserveScroll: true });
}
</script>

<template>
    <div
        class="flex flex-col gap-3 rounded-md border bg-surface p-4 text-sm print:hidden"
    >
        <p class="font-medium">¿Qué te parece la propuesta?</p>
        <div v-if="!rechazando" class="flex flex-wrap gap-2">
            <Button
                type="button"
                :disabled="formulario.processing"
                @click="aceptar"
            >
                Aceptar cotización
            </Button>
            <Button type="button" variant="outline" @click="rechazando = true">
                Rechazar
            </Button>
        </div>
        <form v-else class="flex flex-col gap-2" @submit.prevent="rechazar">
            <label class="grid gap-1.5">
                <span>Cuéntanos el motivo (opcional)</span>
                <Textarea
                    v-model="formulario.motivo"
                    rows="3"
                    maxlength="500"
                />
            </label>
            <div class="flex gap-2">
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="formulario.processing"
                >
                    Confirmar rechazo
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    @click="rechazando = false"
                >
                    Volver
                </Button>
            </div>
        </form>
    </div>
</template>
