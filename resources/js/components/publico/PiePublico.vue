<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const empresa = computed(() => page.props.empresa);
const anio = new Date().getFullYear();
</script>

<template>
    <footer class="border-t">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-10 sm:flex-row sm:items-start sm:justify-between sm:px-6"
        >
            <div class="space-y-1">
                <p class="text-sm font-medium text-foreground">
                    {{ empresa?.nombre ?? 'KREA LAB' }}
                </p>
                <p class="text-sm text-muted-foreground">Hecho para ti</p>
            </div>

            <address
                v-if="empresa?.telefono || empresa?.correo || empresa?.horario"
                class="flex flex-col gap-1 text-sm text-muted-foreground not-italic"
            >
                <a
                    v-if="empresa.telefono"
                    :href="`tel:${empresa.telefono.replace(/\s+/g, '')}`"
                    class="hover:text-foreground"
                    >{{ empresa.telefono }}</a
                >
                <a
                    v-if="empresa.correo"
                    :href="`mailto:${empresa.correo}`"
                    class="hover:text-foreground"
                    >{{ empresa.correo }}</a
                >
                <span v-if="empresa.horario" class="whitespace-pre-line">{{
                    empresa.horario
                }}</span>
            </address>
        </div>
        <div class="mx-auto w-full max-w-6xl px-4 pb-8 sm:px-6">
            <p class="text-xs text-muted-foreground" data-numerico>
                © {{ anio }} {{ empresa?.nombre ?? 'KREA LAB' }}
            </p>
        </div>
    </footer>
</template>
