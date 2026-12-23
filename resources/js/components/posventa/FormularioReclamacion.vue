<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { RouteDefinition } from '@/wayfinder';
import type { GarantiaFila } from '@/types/posventa';

/** Reclamación de garantía (portal y ERP). La vigencia y la cantidad cubierta las valida el servidor. */
const props = withDefaults(
    defineProps<{
        garantia: GarantiaFila;
        ruta: RouteDefinition<'post'>;
        compacto?: boolean;
    }>(),
    { compacto: false },
);

const emit = defineEmits<{ enviada: [] }>();

const formulario = useForm({
    garantia_id: props.garantia.id,
    cantidad: Number(props.garantia.cantidad) === 1 ? '1' : '',
    descripcion_falla: '',
    fotos: [] as File[],
    clave_idempotencia: nuevaClaveIdempotencia(),
});

const errorGeneral = computed(() => {
    const errores = formulario.errors as Record<string, string | undefined>;

    return errores.garantia ?? errores.garantia_id;
});

function elegirFotos(evento: Event): void {
    formulario.fotos = Array.from(
        (evento.target as HTMLInputElement).files ?? [],
    );
}

function enviar(): void {
    formulario.submit(props.ruta, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('enviada'),
    });
}
</script>

<template>
    <form
        class="flex flex-col gap-4"
        :class="compacto ? 'text-compacto' : 'text-sm'"
        @submit.prevent="enviar"
    >
        <Aviso v-if="errorGeneral" tono="peligro">{{ errorGeneral }}</Aviso>
        <p>
            <span class="font-medium">{{ garantia.descripcion }}</span>
            <span class="block text-xs text-muted-foreground"
                >Garantía vigente hasta {{ garantia.vence }}</span
            >
        </p>
        <CampoFormulario
            v-slot="{ id, invalido, describedBy }"
            etiqueta="Cantidad con falla"
            :error="formulario.errors.cantidad"
            requerido
        >
            <Input
                :id="id"
                v-model="formulario.cantidad"
                inputmode="decimal"
                class="h-8 w-28"
                :aria-invalid="invalido || undefined"
                :aria-describedby="describedBy"
            />
        </CampoFormulario>
        <CampoFormulario
            v-slot="{ id, invalido, describedBy }"
            etiqueta="¿Qué falla?"
            :error="formulario.errors.descripcion_falla"
            requerido
        >
            <Textarea
                :id="id"
                v-model="formulario.descripcion_falla"
                rows="4"
                maxlength="1000"
                :aria-invalid="invalido || undefined"
                :aria-describedby="describedBy"
            />
        </CampoFormulario>
        <CampoFormulario
            v-slot="{ id, describedBy }"
            etiqueta="Fotos"
            ayuda="JPG, PNG o WebP; hasta 8 fotos de 8 MB."
            opcional
        >
            <input
                :id="id"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
                class="text-xs"
                :aria-describedby="describedBy"
                @change="elegirFotos"
            />
        </CampoFormulario>
        <div class="flex justify-end">
            <Button type="submit" :disabled="formulario.processing">
                Enviar reclamación
            </Button>
        </div>
    </form>
</template>
