<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Eye, EyeOff, Printer } from '@lucide/vue';
import { formatearCantidad } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { hoja, show } from '@/routes/admin/inventario/conteos';
import type { ConteoDetalle, LineaConteo } from '@/types/inventario';

/**
 * Hoja de conteo imprimible, sin el layout del ERP. Por omisión es ciega (sin existencia teórica)
 * para no sesgar a quien cuenta. Una lista vacía de layouts sustituye al layout por omisión de `admin/`
 * (Inertia v3 no aplica el predeterminado cuando la página declara el suyo).
 */
defineOptions({ layout: [] });

defineProps<{
    conteo: ConteoDetalle;
    lineas: LineaConteo[];
    mostrarTeorica: boolean;
}>();

function imprimir(): void {
    window.print();
}
</script>

<template>
    <div class="hoja mx-auto max-w-5xl bg-background p-6 text-foreground">
        <Head :title="`Hoja de conteo ${conteo.folio}`" />

        <div
            class="no-imprimir mb-6 flex flex-wrap items-center justify-between gap-2"
        >
            <Button as-child variant="ghost" size="sm">
                <Link :href="show(conteo.id)">
                    <ArrowLeft />
                    Volver al conteo
                </Link>
            </Button>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline" size="sm">
                    <Link
                        :href="
                            mostrarTeorica
                                ? hoja(conteo.id)
                                : hoja(conteo.id, { query: { teorica: 1 } })
                        "
                        preserve-scroll
                    >
                        <EyeOff v-if="mostrarTeorica" />
                        <Eye v-else />
                        {{
                            mostrarTeorica
                                ? 'Ocultar existencia teórica'
                                : 'Mostrar existencia teórica'
                        }}
                    </Link>
                </Button>
                <Button type="button" size="sm" @click="imprimir">
                    <Printer />
                    Imprimir
                </Button>
            </div>
        </div>

        <header class="mb-4 border-b pb-3">
            <h1 class="text-lg font-semibold">Hoja de conteo físico</h1>
            <dl
                class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-4"
            >
                <div>
                    <dt class="text-xs text-muted-foreground">Folio</dt>
                    <dd class="font-mono">{{ conteo.folio }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Almacén</dt>
                    <dd>{{ conteo.almacen }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Ubicación</dt>
                    <dd>{{ conteo.ubicacion ?? 'Todo el almacén' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">
                        Existencia congelada
                    </dt>
                    <dd>{{ conteo.iniciado ?? 'Conteo sin iniciar' }}</dd>
                </div>
            </dl>
            <p class="mt-2 text-xs text-muted-foreground">
                Anota la cantidad contada en la unidad indicada; escribe 0 si no
                hay piezas. Agrega al final los artículos encontrados que no
                aparezcan en la lista.
            </p>
        </header>

        <table class="tabla w-full border-collapse text-sm">
            <thead>
                <tr class="border-b text-left text-xs">
                    <th scope="col" class="py-1.5 pr-2">Ubicación</th>
                    <th scope="col" class="py-1.5 pr-2">Artículo</th>
                    <th scope="col" class="py-1.5 pr-2">SKU</th>
                    <th scope="col" class="py-1.5 pr-2">Lote</th>
                    <th scope="col" class="py-1.5 pr-2">Unidad</th>
                    <th
                        v-if="mostrarTeorica"
                        scope="col"
                        class="py-1.5 pr-2 text-right"
                    >
                        Teórica
                    </th>
                    <th scope="col" class="w-28 py-1.5 pr-2 text-right">
                        Contado
                    </th>
                    <th scope="col" class="w-48 py-1.5">Observaciones</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="linea in lineas"
                    :key="linea.id"
                    class="fila border-b align-top"
                >
                    <td class="py-2 pr-2 font-mono text-xs">
                        {{ linea.ubicacion ?? '—' }}
                    </td>
                    <td class="py-2 pr-2">{{ linea.articulo }}</td>
                    <td class="py-2 pr-2 font-mono text-xs">
                        {{ linea.sku ?? '—' }}
                    </td>
                    <td class="py-2 pr-2 font-mono text-xs">
                        {{ linea.lote ?? '—' }}
                        <span
                            v-if="linea.caducidad"
                            class="block font-sans text-muted-foreground"
                            >Cad. {{ linea.caducidad }}</span
                        >
                    </td>
                    <td class="py-2 pr-2 text-xs">{{ linea.unidad ?? '—' }}</td>
                    <td
                        v-if="mostrarTeorica"
                        class="py-2 pr-2 text-right tabular-nums"
                    >
                        {{ formatearCantidad(linea.cantidad_teorica) }}
                    </td>
                    <td class="py-2 pr-2">
                        <span class="casilla block h-6 border-b" />
                    </td>
                    <td class="py-2">
                        <span class="casilla block h-6 border-b" />
                    </td>
                </tr>
                <tr
                    v-for="extra in 5"
                    :key="`extra-${extra}`"
                    class="fila border-b"
                >
                    <td
                        :colspan="mostrarTeorica ? 8 : 7"
                        class="h-9 text-xs text-muted-foreground"
                    >
                        <span v-if="extra === 1">Artículos encontrados:</span>
                    </td>
                </tr>
            </tbody>
        </table>

        <p
            v-if="lineas.length === 0"
            class="mt-4 text-sm text-muted-foreground"
        >
            La hoja no tiene líneas: inicia el conteo para generarla.
        </p>

        <footer class="firmas mt-12 grid grid-cols-2 gap-12 text-sm">
            <div>
                <div class="h-10 border-b" />
                <p class="mt-1 text-xs text-muted-foreground">
                    Contó (nombre, firma y fecha)
                </p>
            </div>
            <div>
                <div class="h-10 border-b" />
                <p class="mt-1 text-xs text-muted-foreground">
                    Revisó (nombre, firma y fecha)
                </p>
            </div>
        </footer>
    </div>
</template>

<style scoped>
@media print {
    .no-imprimir {
        display: none !important;
    }

    .hoja {
        max-width: none;
        padding: 0;
        background: #fff;
        color: #000;
    }

    .tabla thead {
        display: table-header-group;
    }

    .fila {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .firmas {
        break-inside: avoid;
    }

    .casilla,
    .tabla tr,
    .firmas div {
        border-color: #000;
    }
}

@page {
    margin: 12mm;
}
</style>
