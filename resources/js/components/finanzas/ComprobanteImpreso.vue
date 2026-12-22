<script setup lang="ts">
import { Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { Emisor } from '@/types/finanzas';

/**
 * Comprobante interno imprimible. La leyenda de no-CFDI la entrega el servidor y se muestra siempre.
 */
defineProps<{
    titulo: string;
    folio: string;
    fecha: string | null;
    emisor: Emisor;
    leyenda: string;
}>();

function imprimir(): void {
    window.print();
}
</script>

<template>
    <div class="flex flex-1 flex-col items-center px-4 py-6 print:p-0">
        <div class="mb-4 flex w-full max-w-3xl justify-end print:hidden">
            <Button type="button" size="sm" variant="outline" @click="imprimir">
                <Printer />
                Imprimir
            </Button>
        </div>
        <article
            class="w-full max-w-3xl rounded-md border bg-background p-8 text-compacto print:max-w-none print:border-0 print:p-0"
        >
            <header
                class="flex flex-wrap items-start justify-between gap-4 border-b pb-4"
            >
                <div>
                    <p class="text-base font-semibold">
                        {{
                            emisor.nombre_comercial ||
                            emisor.razon_social ||
                            'Emisor sin configurar'
                        }}
                    </p>
                    <p
                        v-if="emisor.razon_social && emisor.nombre_comercial"
                        class="text-muted-foreground"
                    >
                        {{ emisor.razon_social }}
                    </p>
                    <p v-if="emisor.rfc" class="font-mono text-xs">
                        RFC {{ emisor.rfc }}
                    </p>
                    <p
                        v-if="emisor.domicilio_fiscal"
                        class="text-xs text-muted-foreground"
                    >
                        {{ emisor.domicilio_fiscal }}
                    </p>
                    <p
                        v-if="emisor.telefono || emisor.correo_contacto"
                        class="text-xs text-muted-foreground"
                    >
                        {{
                            [emisor.telefono, emisor.correo_contacto]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                </div>
                <div class="text-right">
                    <h1 class="text-base font-semibold">{{ titulo }}</h1>
                    <p class="font-mono">{{ folio }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ fecha ?? '—' }}
                    </p>
                </div>
            </header>

            <div class="flex flex-col gap-5 py-5">
                <slot />
            </div>

            <footer class="border-t pt-3">
                <p class="text-xs font-medium" data-test="leyenda-no-cfdi">
                    {{ leyenda }}
                </p>
            </footer>
        </article>
    </div>
</template>
