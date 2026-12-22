<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { Plus, Search, Trash2 } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { componentes as rutaComponentes } from '@/routes/admin/catalogo/productos';
import { buscar } from '@/routes/admin/catalogo/variantes';
import type { DisponibilidadPaquete, VarianteElegible } from '@/types/catalogo';

/**
 * Componentes de un producto tipo paquete. El paquete no tiene existencias propias:
 * su disponibilidad es el mínimo de paquetes que alcanzan con cada componente.
 */
const props = defineProps<{
    productoId: number;
    paquete: DisponibilidadPaquete;
    puedeEditar: boolean;
}>();

type Fila = {
    variante_producto_id: number;
    sku: string | null;
    nombre: string;
    cantidad: string;
};

function filasDesdeProps(): Fila[] {
    return props.paquete.componentes.map((c) => ({
        variante_producto_id: c.variante_producto_id,
        sku: c.sku,
        nombre: c.nombre,
        cantidad: Number(c.cantidad).toString(),
    }));
}

const filas = ref<Fila[]>(filasDesdeProps());
const guardando = ref(false);
const errores = ref<Record<string, string>>({});

watch(
    () => props.paquete,
    () => {
        filas.value = filasDesdeProps();
    },
);

const detallePorVariante = computed(
    () =>
        new Map(
            props.paquete.componentes.map((c) => [c.variante_producto_id, c]),
        ),
);

const texto = ref('');
const resultados = ref<VarianteElegible[]>([]);
const buscando = ref(false);
const http = useHttp<Record<string, never>, { variantes: VarianteElegible[] }>(
    {},
);

async function consultar(): Promise<void> {
    buscando.value = true;

    try {
        const respuesta = await http.submit(
            buscar({
                query: {
                    buscar: texto.value.trim(),
                    excluir_producto: String(props.productoId),
                },
            }),
        );
        const ya = new Set(filas.value.map((f) => f.variante_producto_id));
        resultados.value = respuesta.variantes.filter((v) => !ya.has(v.id));
    } catch {
        resultados.value = [];
    } finally {
        buscando.value = false;
    }
}

const consultarConRetraso = useDebounceFn(consultar, 250);

function agregar(variante: VarianteElegible): void {
    filas.value.push({
        variante_producto_id: variante.id,
        sku: variante.sku,
        nombre: variante.nombre,
        cantidad: '1',
    });
    resultados.value = resultados.value.filter((v) => v.id !== variante.id);
}

function quitar(indice: number): void {
    filas.value.splice(indice, 1);
}

function guardar(): void {
    router.put(
        rutaComponentes(props.productoId).url,
        {
            componentes: filas.value.map((f) => ({
                variante_producto_id: f.variante_producto_id,
                cantidad: f.cantidad,
            })),
        },
        {
            preserveScroll: true,
            onStart: () => {
                guardando.value = true;
                errores.value = {};
            },
            onError: (e) => {
                errores.value = e;
            },
            onFinish: () => {
                guardando.value = false;
            },
        },
    );
}

function formatear(valor: string | null): string {
    return valor === null ? '—' : Number(valor).toLocaleString('es-MX');
}
</script>

<template>
    <section
        class="max-w-4xl rounded-md border bg-surface"
        aria-labelledby="titulo-paquete"
    >
        <div
            class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-b px-4 py-2.5"
        >
            <h2 id="titulo-paquete" class="text-compacto font-medium">
                Componentes del paquete
            </h2>
            <p class="text-xs text-muted-foreground">
                Disponibles:
                <span class="font-medium text-foreground" data-numerico>{{
                    paquete.disponible === null
                        ? 'sin límite por existencias'
                        : formatear(paquete.disponible)
                }}</span>
            </p>
        </div>

        <div class="flex flex-col gap-3 p-4">
            <Aviso tono="info">
                El paquete no tiene existencias propias. Su disponibilidad es el
                menor número de paquetes que alcanza con la existencia libre de
                cada componente que controla inventario. Un paquete no puede
                contener otros paquetes.
            </Aviso>

            <EstadoVacio
                v-if="filas.length === 0"
                titulo="Sin componentes"
                descripcion="Agrega las variantes que forman el paquete."
            />

            <div v-else class="overflow-x-auto">
                <table class="w-full text-compacto">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="py-1.5 pr-3 font-medium">Variante</th>
                            <th class="w-28 py-1.5 pr-3 font-medium">
                                Cantidad
                            </th>
                            <th class="py-1.5 pr-3 text-right font-medium">
                                Existencia libre
                            </th>
                            <th class="py-1.5 pr-3 text-right font-medium">
                                Alcanza para
                            </th>
                            <th v-if="puedeEditar" class="w-10" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(fila, indice) in filas"
                            :key="fila.variante_producto_id"
                            class="border-b last:border-0"
                        >
                            <td class="py-1.5 pr-3">
                                <span class="block">{{ fila.nombre }}</span>
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ fila.sku }}</span
                                >
                                <span
                                    v-if="
                                        detallePorVariante.get(
                                            fila.variante_producto_id,
                                        )?.activo === false
                                    "
                                    class="ml-2 text-xs text-destructive"
                                    >Inactiva</span
                                >
                                <InputError
                                    :message="
                                        errores[
                                            `componentes.${indice}.variante_producto_id`
                                        ]
                                    "
                                />
                            </td>
                            <td class="py-1.5 pr-3">
                                <Input
                                    v-model="fila.cantidad"
                                    inputmode="decimal"
                                    class="h-8"
                                    :disabled="!puedeEditar"
                                    :aria-label="`Cantidad de ${fila.nombre}`"
                                />
                                <InputError
                                    :message="
                                        errores[
                                            `componentes.${indice}.cantidad`
                                        ]
                                    "
                                />
                            </td>
                            <td class="py-1.5 pr-3 text-right" data-numerico>
                                <template
                                    v-if="
                                        detallePorVariante.has(
                                            fila.variante_producto_id,
                                        )
                                    "
                                >
                                    {{
                                        detallePorVariante.get(
                                            fila.variante_producto_id,
                                        )?.controla_inventario
                                            ? formatear(
                                                  detallePorVariante.get(
                                                      fila.variante_producto_id,
                                                  )?.existencia ?? null,
                                              )
                                            : 'Sin control'
                                    }}
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >Sin guardar</span
                                >
                            </td>
                            <td class="py-1.5 pr-3 text-right" data-numerico>
                                {{
                                    formatear(
                                        detallePorVariante.get(
                                            fila.variante_producto_id,
                                        )?.paquetes_posibles ?? null,
                                    )
                                }}
                            </td>
                            <td v-if="puedeEditar" class="py-1.5 text-right">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-7"
                                    :aria-label="`Quitar ${fila.nombre}`"
                                    @click="quitar(indice)"
                                >
                                    <Trash2 />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <InputError :message="errores.componentes" />

            <div v-if="puedeEditar" class="flex flex-col gap-2">
                <div class="relative max-w-md">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="texto"
                        class="h-8 pl-8"
                        placeholder="Buscar variante por nombre o SKU"
                        aria-label="Buscar variante para agregar"
                        @update:model-value="consultarConRetraso"
                        @focus="consultar"
                    />
                </div>
                <Spinner v-if="buscando" />
                <ul
                    v-else-if="resultados.length > 0"
                    class="max-w-md divide-y rounded-md border text-compacto"
                >
                    <li
                        v-for="variante in resultados"
                        :key="variante.id"
                        class="flex items-center gap-2 px-2.5 py-1.5"
                    >
                        <div class="min-w-0 flex-1">
                            <span class="block truncate">{{
                                variante.nombre
                            }}</span>
                            <span
                                class="font-mono text-xs text-muted-foreground"
                                >{{ variante.sku }}</span
                            >
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7"
                            @click="agregar(variante)"
                        >
                            <Plus />
                            Agregar
                        </Button>
                    </li>
                </ul>

                <div>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="guardando"
                        @click="guardar"
                    >
                        <Spinner v-if="guardando" />
                        Guardar componentes
                    </Button>
                </div>
            </div>
        </div>
    </section>
</template>
