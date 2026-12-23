<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import AgregarAlCarrito from '@/components/tienda/AgregarAlCarrito.vue';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import Precio from '@/components/tienda/Precio.vue';
import TarjetaProducto from '@/components/tienda/TarjetaProducto.vue';
import { etiquetasDisponibilidad } from '@/lib/tienda';
import type { PropsProducto, VarianteProductoPublica } from '@/types/tienda';

/**
 * Detalle de producto. La variante se resuelve en el cliente a partir de los datos del servidor
 * (combinación de valores de atributos); precios y disponibilidad vienen calculados del servidor.
 *
 * Área de compra: `AgregarAlCarrito` envía `varianteSeleccionada.id`, la cantidad y las respuestas de
 * personalización; los productos sujetos a cotización solo muestran «Solicitar cotización».
 */
const props = defineProps<PropsProducto>();

const predeterminada = computed<VarianteProductoPublica | null>(
    () =>
        props.producto.variantes.find((v) => v.esPredeterminada) ??
        props.producto.variantes[0] ??
        null,
);

/** atributoId → valorId elegido. */
const seleccion = ref<Record<number, number>>({});

function seleccionInicial(): Record<number, number> {
    const inicial: Record<number, number> = {};
    const variante = predeterminada.value;

    for (const atributo of props.producto.atributos) {
        const valor = atributo.valores.find((v) =>
            variante?.valores.includes(v.id),
        );

        if (valor) {
            inicial[atributo.id] = valor.id;
        }
    }

    return inicial;
}

seleccion.value = seleccionInicial();
watch(
    () => props.producto.id,
    () => {
        seleccion.value = seleccionInicial();
    },
);

function coincide(
    variante: VarianteProductoPublica,
    elegidos: Record<number, number>,
): boolean {
    return Object.values(elegidos).every((valor) =>
        variante.valores.includes(valor),
    );
}

const varianteSeleccionada = computed<VarianteProductoPublica | null>(() => {
    if (props.producto.atributos.length === 0) {
        return predeterminada.value;
    }

    return (
        props.producto.variantes.find((v) => coincide(v, seleccion.value)) ??
        null
    );
});

function valorPosible(atributoId: number, valorId: number): boolean {
    const hipotesis = { ...seleccion.value, [atributoId]: valorId };

    return props.producto.variantes.some((v) => coincide(v, hipotesis));
}

function elegir(atributoId: number, valorId: number): void {
    const hipotesis = { ...seleccion.value, [atributoId]: valorId };

    if (props.producto.variantes.some((v) => coincide(v, hipotesis))) {
        seleccion.value = hipotesis;

        return;
    }

    // Si la combinación no existe, conserva solo el valor nuevo y completa con la primera variante compatible.
    const compatible = props.producto.variantes.find((v) =>
        v.valores.includes(valorId),
    );
    const nueva: Record<number, number> = { [atributoId]: valorId };

    for (const atributo of props.producto.atributos) {
        const valor = atributo.valores.find((x) =>
            compatible?.valores.includes(x.id),
        );

        if (valor) {
            nueva[atributo.id] = valor.id;
        }
    }

    seleccion.value = nueva;
}

const indiceGaleria = ref(0);
const galeriaOrdenada = computed(() => {
    const id = varianteSeleccionada.value?.id;
    const propias = props.producto.galeria.filter((e) => e.varianteId === id);
    const generales = props.producto.galeria.filter(
        (e) => e.varianteId === null,
    );
    const resultado = [...propias, ...generales];

    return resultado.length > 0 ? resultado : props.producto.galeria;
});
const elementoActivo = computed(
    () =>
        galeriaOrdenada.value[indiceGaleria.value] ??
        galeriaOrdenada.value[0] ??
        null,
);

watch(varianteSeleccionada, () => {
    indiceGaleria.value = 0;
});

function medida(valor: string | null): string | null {
    if (valor === null) {
        return null;
    }

    return valor.replace(/\.?0+$/, '');
}

const dimensiones = computed(() => {
    const d = varianteSeleccionada.value?.dimensiones;

    if (!d) {
        return null;
    }

    const partes = [d.largoMm, d.anchoMm, d.altoMm].map(medida);

    return partes.every((p) => p !== null) ? `${partes.join(' × ')} mm` : null;
});
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="seo" />
        <div
            class="contenedor-tienda flex w-full flex-col gap-10 pt-8 pb-20 lg:pt-12"
        >
            <Migas :migas="migas" />

            <div class="grid gap-10 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <section aria-label="Galería" class="flex flex-col gap-3">
                    <div
                        class="aspect-square overflow-hidden rounded-md bg-muted"
                    >
                        <template v-if="elementoActivo">
                            <iframe
                                v-if="elementoActivo.incrustado"
                                :src="elementoActivo.incrustado"
                                :title="elementoActivo.medio.alt"
                                class="h-full w-full"
                                loading="lazy"
                                allow="encrypted-media; picture-in-picture"
                                allowfullscreen
                                referrerpolicy="strict-origin-when-cross-origin"
                            />
                            <ImagenMedio
                                v-else
                                :medio="elementoActivo.medio"
                                :prioridad="indiceGaleria === 0"
                                carga="eager"
                                sizes="(min-width: 1360px) 760px, (min-width: 1024px) 56vw, 100vw"
                                clase="h-full w-full"
                            />
                        </template>
                    </div>
                    <ul
                        v-if="galeriaOrdenada.length > 1"
                        class="flex flex-wrap gap-2"
                    >
                        <li
                            v-for="(elemento, i) in galeriaOrdenada"
                            :key="elemento.id"
                        >
                            <button
                                type="button"
                                class="size-16 overflow-hidden rounded-md border-2 bg-muted outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :class="
                                    i === indiceGaleria
                                        ? 'border-foreground'
                                        : 'border-transparent'
                                "
                                :aria-label="`Ver ${elemento.medio.tipo === 'video' ? 'video' : 'imagen'} ${i + 1}`"
                                :aria-pressed="i === indiceGaleria"
                                @click="indiceGaleria = i"
                            >
                                <img
                                    v-if="elemento.medio.tipo === 'imagen'"
                                    :src="elemento.medio.url"
                                    :srcset="elemento.medio.srcset ?? undefined"
                                    :sizes="
                                        elemento.medio.srcset
                                            ? '64px'
                                            : undefined
                                    "
                                    width="64"
                                    height="64"
                                    loading="lazy"
                                    decoding="async"
                                    alt=""
                                    class="h-full w-full object-cover"
                                />
                                <span v-else class="text-xs">Video</span>
                            </button>
                        </li>
                    </ul>
                </section>

                <section
                    class="flex flex-col gap-6"
                    aria-labelledby="titulo-producto"
                >
                    <div class="flex flex-col gap-2">
                        <Link
                            v-if="producto.categoria"
                            :href="producto.categoria.url"
                            prefetch
                            class="inline-flex min-h-11 w-fit items-center font-mono text-tecnico tracking-wide text-muted-foreground uppercase outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring sm:min-h-6"
                            >{{ producto.categoria.nombre }}</Link
                        >
                        <h1
                            id="titulo-producto"
                            class="titular text-subtitulo lg:text-[2.75rem] lg:leading-tight"
                        >
                            {{ producto.nombre }}
                        </h1>
                        <p
                            v-if="varianteSeleccionada?.sku ?? producto.sku"
                            class="font-mono text-xs text-muted-foreground"
                        >
                            SKU {{ varianteSeleccionada?.sku ?? producto.sku }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-1">
                        <Precio
                            v-if="varianteSeleccionada"
                            tamano="grande"
                            :precio-centavos="
                                varianteSeleccionada.precioCentavos
                            "
                            :precio-anterior-centavos="
                                varianteSeleccionada.precioAnteriorCentavos
                            "
                        />
                        <p v-else class="text-sm text-muted-foreground">
                            Esta combinación no está disponible.
                        </p>
                        <p
                            v-if="varianteSeleccionada?.precioCentavos !== null"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                producto.precioIncluyeImpuestos
                                    ? 'Precio con impuestos incluidos'
                                    : 'Precio más impuestos'
                            }}
                        </p>
                    </div>

                    <p
                        v-if="producto.descripcionCorta"
                        class="whitespace-pre-line text-muted-foreground"
                    >
                        {{ producto.descripcionCorta }}
                    </p>

                    <fieldset
                        v-for="atributo in producto.atributos"
                        :key="atributo.id"
                        class="flex flex-col gap-2"
                    >
                        <legend class="mb-2 text-sm font-medium">
                            {{ atributo.nombre }}
                        </legend>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="valor in atributo.valores"
                                :key="valor.id"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-10"
                                :class="[
                                    seleccion[atributo.id] === valor.id
                                        ? 'border-foreground font-medium'
                                        : 'border-border',
                                    valorPosible(atributo.id, valor.id)
                                        ? ''
                                        : 'opacity-50',
                                ]"
                                :aria-pressed="
                                    seleccion[atributo.id] === valor.id
                                "
                                @click="elegir(atributo.id, valor.id)"
                            >
                                <span
                                    v-if="valor.colorHex"
                                    class="size-4 rounded-full border"
                                    :style="{ backgroundColor: valor.colorHex }"
                                    aria-hidden="true"
                                />
                                {{ valor.valor }}
                            </button>
                        </div>
                    </fieldset>

                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 border-y py-4 text-sm"
                    >
                        <template v-if="varianteSeleccionada">
                            <dt class="text-muted-foreground">
                                Disponibilidad
                            </dt>
                            <dd>
                                {{
                                    etiquetasDisponibilidad[
                                        varianteSeleccionada.disponibilidad
                                    ]
                                }}
                            </dd>
                        </template>
                        <template v-if="producto.diasFabricacion">
                            <dt class="text-muted-foreground">
                                Tiempo de fabricación
                            </dt>
                            <dd>
                                {{ producto.diasFabricacion }}
                                {{
                                    producto.diasFabricacion === 1
                                        ? 'día'
                                        : 'días'
                                }}
                            </dd>
                        </template>
                        <template v-if="dimensiones">
                            <dt class="text-muted-foreground">Dimensiones</dt>
                            <dd class="tabular-nums">{{ dimensiones }}</dd>
                        </template>
                        <template
                            v-if="varianteSeleccionada?.dimensiones.pesoGramos"
                        >
                            <dt class="text-muted-foreground">Peso</dt>
                            <dd class="tabular-nums">
                                {{
                                    medida(
                                        varianteSeleccionada.dimensiones
                                            .pesoGramos,
                                    )
                                }}
                                g
                            </dd>
                        </template>
                        <template v-if="producto.requiereAprobacionDiseno">
                            <dt class="text-muted-foreground">Diseño</dt>
                            <dd>
                                Requiere aprobación del diseño antes de fabricar
                            </dd>
                        </template>
                    </dl>

                    <section
                        v-if="producto.opcionesPersonalizacion.length"
                        aria-labelledby="titulo-personalizacion"
                        class="flex flex-col gap-3"
                    >
                        <h2
                            id="titulo-personalizacion"
                            class="text-sm font-medium"
                        >
                            Opciones de personalización
                        </h2>
                        <ul class="flex flex-col gap-3 text-sm">
                            <li
                                v-for="opcion in producto.opcionesPersonalizacion"
                                :key="opcion.id"
                                class="flex flex-col gap-1"
                            >
                                <span class="font-medium">
                                    {{ opcion.etiqueta }}
                                    <span
                                        v-if="opcion.esObligatoria"
                                        class="font-normal text-muted-foreground"
                                        >(obligatoria)</span
                                    >
                                </span>
                                <span
                                    v-if="opcion.instrucciones"
                                    class="whitespace-pre-line text-muted-foreground"
                                    >{{ opcion.instrucciones }}</span
                                >
                                <span
                                    v-if="opcion.maxCaracteres"
                                    class="text-xs text-muted-foreground"
                                    >Hasta
                                    {{ opcion.maxCaracteres }} caracteres</span
                                >
                                <span
                                    v-if="opcion.cargoAdicionalCentavos > 0"
                                    class="text-xs text-muted-foreground"
                                    >Cargo adicional
                                    {{
                                        formatearCentavos(
                                            opcion.cargoAdicionalCentavos,
                                        )
                                    }}</span
                                >
                                <span
                                    v-if="opcion.diasAdicionales > 0"
                                    class="text-xs text-muted-foreground"
                                    >+{{ opcion.diasAdicionales }}
                                    {{
                                        opcion.diasAdicionales === 1
                                            ? 'día'
                                            : 'días'
                                    }}
                                    de fabricación</span
                                >
                                <ul
                                    v-if="opcion.valores.length"
                                    class="flex flex-wrap gap-2 pt-1"
                                >
                                    <li
                                        v-for="valor in opcion.valores"
                                        :key="valor.id"
                                        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs"
                                    >
                                        <span
                                            v-if="valor.colorHex"
                                            class="size-3 rounded-full border"
                                            :style="{
                                                backgroundColor: valor.colorHex,
                                            }"
                                            aria-hidden="true"
                                        />
                                        {{ valor.valor }}
                                        <span
                                            v-if="
                                                valor.cargoAdicionalCentavos > 0
                                            "
                                            class="text-muted-foreground"
                                            >+{{
                                                formatearCentavos(
                                                    valor.cargoAdicionalCentavos,
                                                )
                                            }}</span
                                        >
                                    </li>
                                </ul>
                            </li>
                        </ul>
                    </section>

                    <div
                        id="area-compra"
                        :data-variante-id="
                            varianteSeleccionada?.id ?? undefined
                        "
                        class="flex flex-col gap-3"
                    >
                        <AgregarAlCarrito
                            :variante="varianteSeleccionada"
                            :opciones="producto.opcionesPersonalizacion"
                            :cotizacion-url="cotizacionUrl"
                        />
                    </div>

                    <div
                        v-if="producto.descripcion"
                        class="flex flex-col gap-2 text-sm"
                    >
                        <h2 class="font-medium">Descripción</h2>
                        <p class="whitespace-pre-line text-muted-foreground">
                            {{ producto.descripcion }}
                        </p>
                    </div>
                    <div
                        v-if="producto.instruccionesCuidado"
                        class="flex flex-col gap-2 text-sm"
                    >
                        <h2 class="font-medium">Cuidados</h2>
                        <p class="whitespace-pre-line text-muted-foreground">
                            {{ producto.instruccionesCuidado }}
                        </p>
                    </div>
                    <div
                        v-if="producto.condicionesEnvio"
                        class="flex flex-col gap-2 text-sm"
                    >
                        <h2 class="font-medium">Envío</h2>
                        <p class="whitespace-pre-line text-muted-foreground">
                            {{ producto.condicionesEnvio }}
                        </p>
                    </div>
                </section>
            </div>

            <section
                v-if="relacionados.length"
                aria-labelledby="titulo-relacionados"
                class="flex flex-col gap-6 border-t border-sup-borde pt-10"
            >
                <h2 id="titulo-relacionados" class="titular text-subtitulo">
                    Productos relacionados
                </h2>
                <ul
                    class="grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-4 lg:gap-x-6"
                >
                    <li
                        v-for="relacionado in relacionados"
                        :key="relacionado.id"
                    >
                        <TarjetaProducto
                            :producto="relacionado"
                            sizes="(min-width: 1360px) 320px, (min-width: 640px) 24vw, 50vw"
                        />
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
