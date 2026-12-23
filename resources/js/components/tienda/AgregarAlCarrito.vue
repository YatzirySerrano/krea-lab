<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { store as agregarLinea } from '@/routes/tienda/carrito/lineas';
import { index as carritoIndex } from '@/routes/tienda/carrito';
import type {
    OpcionPersonalizacionPublica,
    VarianteProductoPublica,
} from '@/types/tienda';

/**
 * Agregar al carrito desde la ficha del producto. Solo envía variante, cantidad y respuestas de
 * personalización: el precio y la validación se resuelven en el servidor.
 *
 * Las opciones de tipo archivo aún no se capturan en línea: si una es obligatoria el producto se atiende por
 * cotización (no se ofrece agregar).
 */
const props = defineProps<{
    variante: VarianteProductoPublica | null;
    opciones: OpcionPersonalizacionPublica[];
    cotizacionUrl: string | null;
}>();

const form = useForm<{
    variante_id: number | null;
    cantidad: number;
    personalizacion: Record<string, string>;
}>({
    variante_id: props.variante?.id ?? null,
    cantidad: 1,
    personalizacion: {},
});

watch(
    () => props.variante?.id,
    (id) => {
        form.variante_id = id ?? null;
        form.clearErrors();
    },
);

const opcionesCapturables = computed(() =>
    props.opciones.filter((opcion) => opcion.tipo !== 'archivo'),
);
const requiereArchivo = computed(() =>
    props.opciones.some(
        (opcion) => opcion.tipo === 'archivo' && opcion.esObligatoria,
    ),
);
const vendible = computed(
    () =>
        props.variante !== null &&
        !props.variante.sujetoACotizacion &&
        props.variante.disponibilidad !== 'agotado' &&
        !requiereArchivo.value,
);
/** Error de validación de una opción de personalización (`personalizacion.<id>`). */
function errorOpcion(id: number): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `personalizacion.${id}`
    ];
}

const errores = computed(() =>
    Object.entries(form.errors as Record<string, string>)
        .filter(([campo]) => campo !== 'cantidad')
        .map(([, mensaje]) => mensaje),
);

function agregar(): void {
    form.post(agregarLinea().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('cantidad');
        },
    });
}
</script>

<template>
    <form
        v-if="vendible"
        class="flex flex-col gap-4"
        novalidate
        @submit.prevent="agregar"
    >
        <fieldset v-if="opcionesCapturables.length" class="flex flex-col gap-4">
            <legend class="mb-1 text-sm font-medium">
                Personaliza tu pieza
            </legend>
            <div
                v-for="opcion in opcionesCapturables"
                :key="opcion.id"
                class="flex flex-col gap-1.5 text-sm"
            >
                <label
                    :for="`personalizacion-${opcion.id}`"
                    class="font-medium"
                >
                    {{ opcion.etiqueta }}
                    <span
                        v-if="!opcion.esObligatoria"
                        class="font-normal text-muted-foreground"
                        >(opcional)</span
                    >
                </label>
                <select
                    v-if="opcion.valores.length"
                    :id="`personalizacion-${opcion.id}`"
                    v-model="form.personalizacion[String(opcion.id)]"
                    :aria-invalid="errorOpcion(opcion.id) ? 'true' : undefined"
                    :aria-describedby="
                        errorOpcion(opcion.id)
                            ? `error-personalizacion-${opcion.id}`
                            : undefined
                    "
                    :required="opcion.esObligatoria"
                    class="h-11 rounded-md border bg-background px-3"
                >
                    <option value="">Elige una opción</option>
                    <option
                        v-for="valor in opcion.valores"
                        :key="valor.id"
                        :value="String(valor.id)"
                    >
                        {{ valor.valor
                        }}{{
                            valor.cargoAdicionalCentavos > 0
                                ? ` (+${formatearCentavos(valor.cargoAdicionalCentavos)})`
                                : ''
                        }}
                    </option>
                </select>
                <textarea
                    v-else-if="opcion.tipo === 'texto_largo'"
                    :id="`personalizacion-${opcion.id}`"
                    v-model="form.personalizacion[String(opcion.id)]"
                    :aria-invalid="errorOpcion(opcion.id) ? 'true' : undefined"
                    :aria-describedby="
                        errorOpcion(opcion.id)
                            ? `error-personalizacion-${opcion.id}`
                            : undefined
                    "
                    :maxlength="opcion.maxCaracteres ?? undefined"
                    :required="opcion.esObligatoria"
                    rows="3"
                    class="rounded-md border bg-background px-3 py-2"
                />
                <input
                    v-else-if="opcion.tipo === 'color'"
                    :id="`personalizacion-${opcion.id}`"
                    v-model="form.personalizacion[String(opcion.id)]"
                    :aria-invalid="errorOpcion(opcion.id) ? 'true' : undefined"
                    :aria-describedby="
                        errorOpcion(opcion.id)
                            ? `error-personalizacion-${opcion.id}`
                            : undefined
                    "
                    type="color"
                    class="h-11 w-20 rounded-md border bg-background px-1"
                />
                <input
                    v-else
                    :id="`personalizacion-${opcion.id}`"
                    v-model="form.personalizacion[String(opcion.id)]"
                    :aria-invalid="errorOpcion(opcion.id) ? 'true' : undefined"
                    :aria-describedby="
                        errorOpcion(opcion.id)
                            ? `error-personalizacion-${opcion.id}`
                            : undefined
                    "
                    :type="opcion.tipo === 'numero' ? 'number' : 'text'"
                    :inputmode="
                        opcion.tipo === 'numero' ? 'decimal' : undefined
                    "
                    :maxlength="opcion.maxCaracteres ?? undefined"
                    :required="opcion.esObligatoria"
                    class="h-11 rounded-md border bg-background px-3"
                />
                <p
                    v-if="errorOpcion(opcion.id)"
                    :id="`error-personalizacion-${opcion.id}`"
                    class="text-xs text-destructive"
                >
                    {{ errorOpcion(opcion.id) }}
                </p>
            </div>
        </fieldset>

        <div class="flex items-end gap-3">
            <div class="flex flex-col gap-1.5 text-sm">
                <label for="cantidad-compra" class="font-medium"
                    >Cantidad</label
                >
                <input
                    id="cantidad-compra"
                    v-model.number="form.cantidad"
                    type="number"
                    min="1"
                    inputmode="numeric"
                    class="h-11 w-20 rounded-md border bg-background px-3"
                    :aria-invalid="form.errors.cantidad ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.cantidad ? 'error-cantidad' : undefined
                    "
                />
            </div>
            <button
                type="submit"
                class="inline-flex h-11 flex-1 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background outline-none hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:opacity-60"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Agregando…' : 'Agregar al carrito' }}
            </button>
        </div>
        <p
            v-if="form.errors.cantidad"
            id="error-cantidad"
            class="text-xs text-destructive"
        >
            {{ form.errors.cantidad }}
        </p>
        <ul v-if="errores.length" class="text-xs text-destructive" role="alert">
            <li v-for="mensaje in errores" :key="mensaje">{{ mensaje }}</li>
        </ul>
        <p v-if="form.recentlySuccessful" class="text-sm" role="status">
            Listo.
            <Link
                :href="carritoIndex()"
                class="inline-flex min-h-11 items-center underline underline-offset-4 sm:min-h-0"
                >Ver carrito</Link
            >
        </p>
    </form>
    <div v-else class="flex flex-col gap-3">
        <p
            v-if="
                variante?.disponibilidad === 'agotado' &&
                !variante.sujetoACotizacion
            "
            class="text-sm text-muted-foreground"
        >
            Esta presentación está agotada por ahora.
        </p>
        <a
            v-if="cotizacionUrl"
            :href="cotizacionUrl"
            class="inline-flex h-11 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90"
            >Solicitar cotización</a
        >
    </div>
</template>
