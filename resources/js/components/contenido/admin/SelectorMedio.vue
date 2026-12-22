<script setup lang="ts">
import { computed } from 'vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { Skeleton } from '@/components/ui/skeleton';
import type { MedioOpcion, MedioSimple } from '@/types/contenidoAdmin';

/**
 * Selector de un archivo de la biblioteca de medios (valor = id en texto; vacío = ninguno).
 * Si `medios` es `undefined` (prop diferida aún sin cargar) muestra un esqueleto.
 */
const props = withDefaults(
    defineProps<{
        medios: (MedioOpcion | MedioSimple)[] | undefined;
        soloImagenes?: boolean;
        id?: string;
        invalido?: boolean;
        describedBy?: string;
    }>(),
    {
        soloImagenes: false,
        id: undefined,
        invalido: false,
        describedBy: undefined,
    },
);

const valor = defineModel<string>({ default: '' });

const disponibles = computed(() =>
    (props.medios ?? []).filter(
        (medio) => !props.soloImagenes || medio.tipo === 'imagen',
    ),
);

const opciones = computed(() =>
    disponibles.value.map((medio) => ({
        valor: String(medio.id),
        etiqueta: `${medio.tipo === 'video' ? 'Video' : 'Imagen'} · ${medio.nombre}`,
    })),
);

const miniatura = computed(() => {
    const elegido = disponibles.value.find(
        (medio) => String(medio.id) === valor.value,
    );

    return elegido && 'miniatura' in elegido ? elegido.miniatura : null;
});
</script>

<template>
    <Skeleton v-if="medios === undefined" class="h-8 w-full animate-pulse" />
    <div v-else class="flex items-center gap-2">
        <img
            v-if="miniatura"
            :src="miniatura"
            alt=""
            class="size-8 shrink-0 rounded-sm border object-cover"
            loading="lazy"
        />
        <CampoSelect
            :id="id"
            v-model="valor"
            class="min-w-0 flex-1"
            :opciones="opciones"
            texto-vacio="Sin archivo"
            :invalido="invalido"
            :described-by="describedBy"
        />
    </div>
</template>
