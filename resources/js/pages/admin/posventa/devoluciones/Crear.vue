<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { claseSeccion } from '@/components/finanzas/estados';
import FormularioDevolucion from '@/components/posventa/FormularioDevolucion.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, store } from '@/routes/admin/posventa/devoluciones';
import type { OpcionSelector } from '@/types';
import type { VentaDevolvible } from '@/types/posventa';

const props = defineProps<{
    busqueda: string;
    venta: VentaDevolvible | null;
    motivos: OpcionSelector[];
    resoluciones: OpcionSelector[];
    politica: {
        dias_ventana: number | null;
        regla_personalizados: string | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Devoluciones', href: index() },
            { title: 'Registrar', href: create() },
        ],
    },
});

const folio = ref(props.busqueda);

function buscar(): void {
    router.get(
        create.url({ query: { venta: folio.value.trim() } }),
        {},
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Registrar devolución" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Registrar devolución"
            descripcion="Captura una devolución a nombre del cliente sobre una venta reconocida."
        />
        <div class="flex max-w-4xl flex-col gap-5 px-4 py-6 md:px-6">
            <Aviso
                v-if="politica.dias_ventana === null"
                tono="advertencia"
                titulo="Ventana de devolución pendiente de configurar"
            >
                Sin ventana configurada el portal no acepta solicitudes. Desde
                el ERP sí puedes capturarlas.
            </Aviso>
            <form class="flex items-end gap-2" @submit.prevent="buscar">
                <label class="grid gap-1.5 text-compacto">
                    <span>Folio de la venta</span>
                    <Input
                        v-model="folio"
                        class="h-8 w-56 font-mono"
                        placeholder="VTA-…"
                    />
                </label>
                <Button type="submit" size="sm" variant="outline"
                    ><Search />Buscar</Button
                >
            </form>

            <Aviso v-if="busqueda !== '' && venta === null" tono="peligro">
                No encontramos la venta {{ busqueda }}.
            </Aviso>

            <template v-if="venta">
                <section :class="claseSeccion" class="px-4 py-3 text-compacto">
                    <p class="font-medium">
                        Venta <span class="font-mono">{{ venta.folio }}</span> ·
                        {{ venta.fecha }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ venta.cliente ?? 'Sin cliente registrado' }}
                        <template v-if="venta.fin_ventana">
                            · Ventana hasta {{ venta.fin_ventana }}</template
                        >
                    </p>
                </section>
                <Aviso v-if="venta.tiene_cliente === false" tono="peligro">
                    La venta no tiene cliente: registra primero al cliente para
                    tramitar la devolución.
                </Aviso>
                <FormularioDevolucion
                    v-else
                    :venta="venta"
                    :motivos="motivos"
                    :resoluciones="resoluciones"
                    :ruta="store()"
                    texto-enviar="Registrar devolución"
                    compacto
                />
            </template>
        </div>
    </div>
</template>
