<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const empresa = computed(() => page.props.empresa);
const hayContacto = computed(() =>
    Boolean(
        empresa.value?.telefono ||
        empresa.value?.correo ||
        empresa.value?.horario,
    ),
);
</script>

<template>
    <Head title="Hecho para ti" />

    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-4 sm:px-6">
        <section
            class="flex flex-col gap-6 py-20 sm:py-28 lg:py-36"
            aria-labelledby="titulo-inicio"
        >
            <p
                class="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase"
            >
                {{ empresa?.nombre ?? 'KREA LAB' }}
            </p>
            <h1
                id="titulo-inicio"
                class="max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-foreground sm:text-7xl"
            >
                Hecho para ti
            </h1>
            <p class="max-w-xl text-lg text-muted-foreground">
                Estamos preparando nuestro catálogo en línea.
            </p>
        </section>

        <section
            v-if="hayContacto && empresa"
            class="mb-20 grid gap-6 border-t pt-8 sm:grid-cols-[12rem_minmax(0,1fr)]"
            aria-labelledby="titulo-contacto"
        >
            <h2
                id="titulo-contacto"
                class="text-sm font-medium text-foreground"
            >
                Contacto
            </h2>
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                <div v-if="empresa.telefono" class="space-y-1">
                    <dt class="text-muted-foreground">Teléfono</dt>
                    <dd>
                        <a
                            :href="`tel:${empresa.telefono.replace(/\s+/g, '')}`"
                            class="text-foreground underline-offset-4 hover:underline"
                            >{{ empresa.telefono }}</a
                        >
                    </dd>
                </div>
                <div v-if="empresa.correo" class="space-y-1">
                    <dt class="text-muted-foreground">Correo</dt>
                    <dd>
                        <a
                            :href="`mailto:${empresa.correo}`"
                            class="break-all text-foreground underline-offset-4 hover:underline"
                            >{{ empresa.correo }}</a
                        >
                    </dd>
                </div>
                <div v-if="empresa.horario" class="space-y-1">
                    <dt class="text-muted-foreground">Horario</dt>
                    <dd class="whitespace-pre-line text-foreground">
                        {{ empresa.horario }}
                    </dd>
                </div>
            </dl>
        </section>
    </div>
</template>
