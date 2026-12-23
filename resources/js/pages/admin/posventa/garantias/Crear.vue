<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import FormularioReclamacion from '@/components/posventa/FormularioReclamacion.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, store } from '@/routes/admin/posventa/garantias';
import type { GarantiaFila } from '@/types/posventa';

const props = defineProps<{
    busqueda: string;
    venta: {
        id: number;
        folio: string;
        fecha: string | null;
        cliente: string | null;
        garantias: GarantiaFila[];
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Garantías', href: index() },
            { title: 'Registrar', href: create() },
        ],
    },
});

const folio = ref(props.busqueda);
const elegida = ref<GarantiaFila | null>(null);

function buscar(): void {
    elegida.value = null;
    router.get(
        create.url({ query: { venta: folio.value.trim() } }),
        {},
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Registrar reclamación de garantía" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Registrar reclamación de garantía"
            descripcion="Busca la venta y elige el producto cubierto."
        />
        <div class="flex max-w-4xl flex-col gap-5 px-4 py-6 md:px-6">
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

            <section v-if="venta" :class="claseSeccion">
                <h2 :class="claseTituloSeccion">
                    Venta <span class="font-mono">{{ venta.folio }}</span> ·
                    {{ venta.cliente ?? 'Sin cliente' }}
                </h2>
                <ul class="divide-y text-compacto">
                    <li
                        v-for="garantia in venta.garantias"
                        :key="garantia.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5"
                    >
                        <div>
                            <p>{{ garantia.descripcion }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ garantia.dias_vigencia }} días ({{
                                    garantia.fuente
                                }}) · vence {{ garantia.vence }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <IndicadorEstado
                                :etiqueta="
                                    garantia.vigente ? 'Vigente' : 'Vencida'
                                "
                                :tono="garantia.vigente ? 'exito' : 'neutro'"
                            />
                            <Button
                                v-if="garantia.vigente"
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="elegida = garantia"
                            >
                                Reclamar
                            </Button>
                        </div>
                    </li>
                    <li
                        v-if="venta.garantias.length === 0"
                        class="px-4 py-3 text-muted-foreground"
                    >
                        Ningún producto de esta venta tiene garantía: configura
                        la vigencia en Políticas de posventa.
                    </li>
                </ul>
            </section>

            <section v-if="elegida" :class="claseSeccion" class="p-4">
                <FormularioReclamacion
                    :key="elegida.id"
                    :garantia="elegida"
                    :ruta="store()"
                    compacto
                />
            </section>
        </div>
    </div>
</template>
