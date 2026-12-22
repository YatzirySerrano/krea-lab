<script setup lang="ts">
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import type { OpcionId } from '@/types/contenidoAdmin';

/**
 * Lista compacta con casillas para elegir varios elementos por id; conserva el orden de selección.
 */
const props = withDefaults(
    defineProps<{
        opciones: (OpcionId & { estado?: string })[] | undefined;
        maximo?: number;
        id?: string;
        describedBy?: string;
    }>(),
    { maximo: undefined, id: undefined, describedBy: undefined },
);

const seleccion = defineModel<number[]>({ default: () => [] });
const filtro = ref('');

const visibles = computed(() => {
    const texto = filtro.value.trim().toLocaleLowerCase('es-MX');

    return (props.opciones ?? []).filter(
        (opcion) =>
            texto === '' ||
            opcion.nombre.toLocaleLowerCase('es-MX').includes(texto),
    );
});

function alternar(idOpcion: number, marcado: boolean): void {
    if (marcado) {
        if (
            !seleccion.value.includes(idOpcion) &&
            (props.maximo === undefined ||
                seleccion.value.length < props.maximo)
        ) {
            seleccion.value = [...seleccion.value, idOpcion];
        }

        return;
    }

    seleccion.value = seleccion.value.filter((valor) => valor !== idOpcion);
}
</script>

<template>
    <Skeleton v-if="opciones === undefined" class="h-24 w-full animate-pulse" />
    <div
        v-else
        :id="id"
        class="flex flex-col gap-1.5"
        :aria-describedby="describedBy"
    >
        <Input
            v-model="filtro"
            placeholder="Filtrar…"
            aria-label="Filtrar opciones"
            class="h-7 md:text-compacto"
        />
        <ul class="max-h-40 overflow-y-auto rounded-md border p-1.5">
            <li v-for="opcion in visibles" :key="opcion.id">
                <label
                    class="flex items-center gap-2 rounded px-1 py-0.5 text-compacto hover:bg-muted"
                >
                    <input
                        type="checkbox"
                        class="size-3.5"
                        :checked="seleccion.includes(opcion.id)"
                        @change="
                            alternar(
                                opcion.id,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <span class="min-w-0 flex-1 truncate">{{
                        opcion.nombre
                    }}</span>
                    <span
                        v-if="opcion.estado"
                        class="text-xs text-muted-foreground"
                        >{{ opcion.estado }}</span
                    >
                </label>
            </li>
            <li
                v-if="visibles.length === 0"
                class="px-1 py-0.5 text-xs text-muted-foreground"
            >
                Sin resultados
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            {{ seleccion.length }} seleccionados{{
                maximo !== undefined ? ` (máximo ${maximo})` : ''
            }}
        </p>
    </div>
</template>
