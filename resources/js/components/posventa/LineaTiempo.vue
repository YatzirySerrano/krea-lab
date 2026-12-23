<script setup lang="ts">
import type { EventoPosventa } from '@/types/posventa';

/**
 * Línea de tiempo de una devolución, reclamación o cotización. En el portal el servidor ya filtra los eventos
 * internos y omite usuario e IP.
 */
withDefaults(
    defineProps<{
        eventos: EventoPosventa[];
        titulo?: string;
        compacto?: boolean;
    }>(),
    { titulo: 'Seguimiento', compacto: true },
);
</script>

<template>
    <section
        class="rounded-md border bg-surface"
        aria-labelledby="seccion-seguimiento"
    >
        <h2
            id="seccion-seguimiento"
            class="border-b px-4 py-2.5 font-medium"
            :class="compacto ? 'text-compacto' : 'text-sm'"
        >
            {{ titulo }}
        </h2>
        <ol
            class="flex flex-col gap-0 px-4 py-3"
            :class="compacto ? 'text-compacto' : 'text-sm'"
        >
            <li
                v-for="evento in eventos"
                :key="evento.id"
                class="relative border-l py-2 pl-4"
            >
                <span
                    class="absolute top-3.5 -left-[4.5px] size-2 rounded-full bg-muted-foreground/60"
                    aria-hidden="true"
                />
                <p>{{ evento.descripcion }}</p>
                <p class="text-xs text-muted-foreground">
                    {{ evento.fecha ?? '—' }}
                    <template v-if="evento.usuario !== undefined">
                        · {{ evento.usuario ?? 'Cliente o sistema' }}</template
                    >
                    <template v-if="evento.ip">
                        · IP <span class="font-mono">{{ evento.ip }}</span>
                    </template>
                </p>
            </li>
            <li v-if="eventos.length === 0" class="py-2 text-muted-foreground">
                Sin movimientos todavía.
            </li>
        </ol>
    </section>
</template>
