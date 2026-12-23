<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    formatearCantidad,
    nuevaClaveIdempotencia,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { RouteDefinition } from '@/wayfinder';
import type { OpcionSelector } from '@/types';
import type { VentaDevolvible } from '@/types/posventa';

/**
 * Solicitud de devolución sobre una venta (portal y ERP). Las cantidades, la ventana y la regla de personalizados
 * se validan en el servidor; aquí solo se guía la captura.
 */
const props = withDefaults(
    defineProps<{
        venta: VentaDevolvible;
        motivos: OpcionSelector[];
        resoluciones: OpcionSelector[];
        ruta: RouteDefinition<'post'>;
        textoEnviar?: string;
        compacto?: boolean;
    }>(),
    { textoEnviar: 'Enviar solicitud', compacto: false },
);

const formulario = useForm({
    venta_id: props.venta.id,
    motivo: '',
    descripcion: '',
    resolucion_solicitada: '',
    cantidades: {} as Record<string, string>,
    fotos: [] as File[],
    clave_idempotencia: nuevaClaveIdempotencia(),
});

watch(
    () => props.venta.id,
    () => {
        formulario.reset();
        formulario.venta_id = props.venta.id;
        formulario.clave_idempotencia = nuevaClaveIdempotencia();
    },
);

const lineasSeleccionadas = computed(() =>
    Object.entries(formulario.cantidades)
        .filter(([, cantidad]) => cantidad !== '' && Number(cantidad) > 0)
        .map(([id, cantidad]) => ({
            linea_venta_id: Number(id),
            cantidad,
        })),
);

const errores = computed(
    () => formulario.errors as Record<string, string | undefined>,
);
const errorGeneral = computed(
    () =>
        errores.value.venta ??
        errores.value.lineas ??
        Object.entries(errores.value).find(([clave, valor]) =>
            clave.startsWith('lineas.') && valor ? valor : undefined,
        )?.[1],
);

function elegirFotos(evento: Event): void {
    formulario.fotos = Array.from(
        (evento.target as HTMLInputElement).files ?? [],
    );
}

function enviar(): void {
    formulario
        .transform((datos) => ({
            venta_id: datos.venta_id,
            motivo: datos.motivo,
            descripcion: datos.descripcion,
            resolucion_solicitada: datos.resolucion_solicitada || null,
            lineas: lineasSeleccionadas.value,
            fotos: datos.fotos,
            clave_idempotencia: datos.clave_idempotencia,
        }))
        .submit(props.ruta, { forceFormData: true, preserveScroll: true });
}

const clase = computed(() => (props.compacto ? 'text-compacto' : 'text-sm'));
</script>

<template>
    <form class="flex flex-col gap-5" :class="clase" @submit.prevent="enviar">
        <Aviso v-if="errorGeneral" tono="peligro">{{ errorGeneral }}</Aviso>

        <fieldset class="rounded-md border bg-surface">
            <legend class="sr-only">Productos a devolver</legend>
            <div class="border-b px-4 py-2.5 font-medium">
                ¿Qué productos devuelves?
            </div>
            <ul class="divide-y">
                <li
                    v-for="linea in venta.lineas"
                    :key="linea.id"
                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                >
                    <div class="min-w-0">
                        <p>{{ linea.descripcion }}</p>
                        <p class="text-xs text-muted-foreground">
                            Comprado: {{ formatearCantidad(linea.cantidad) }} ·
                            Disponible para devolver:
                            {{ formatearCantidad(linea.disponible) }}
                            <template v-if="linea.es_personalizado">
                                · Personalizado</template
                            >
                        </p>
                    </div>
                    <label class="flex items-center gap-2">
                        <span class="text-xs text-muted-foreground"
                            >Cantidad</span
                        >
                        <Input
                            v-model="formulario.cantidades[String(linea.id)]"
                            inputmode="decimal"
                            class="h-8 w-24 text-right"
                            :disabled="Number(linea.disponible) <= 0"
                            :aria-label="`Cantidad a devolver de ${linea.descripcion}`"
                            placeholder="0"
                        />
                    </label>
                </li>
            </ul>
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <CampoFormulario
                etiqueta="Motivo"
                :error="formulario.errors.motivo"
                requerido
            >
                <SelectorFiltro
                    v-model="formulario.motivo"
                    :opciones="motivos"
                    etiqueta="Motivo de la devolución"
                    texto-todos="Selecciona un motivo"
                />
            </CampoFormulario>
            <CampoFormulario
                etiqueta="Resolución preferida"
                :error="formulario.errors.resolucion_solicitada"
                ayuda="La resolución final la confirma nuestro equipo tras revisar el producto."
                opcional
            >
                <SelectorFiltro
                    v-model="formulario.resolucion_solicitada"
                    :opciones="resoluciones"
                    etiqueta="Resolución preferida"
                    texto-todos="Sin preferencia"
                />
            </CampoFormulario>
        </div>

        <CampoFormulario
            v-slot="{ id, invalido, describedBy }"
            etiqueta="Describe el problema"
            :error="formulario.errors.descripcion"
            requerido
        >
            <Textarea
                :id="id"
                v-model="formulario.descripcion"
                rows="4"
                maxlength="1000"
                :aria-invalid="invalido || undefined"
                :aria-describedby="describedBy"
            />
        </CampoFormulario>

        <CampoFormulario
            v-slot="{ id, describedBy }"
            etiqueta="Fotos"
            :error="errores.fotos ?? errores['fotos.0']"
            ayuda="JPG, PNG o WebP; hasta 8 fotos de 8 MB."
            opcional
        >
            <input
                :id="id"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
                class="text-xs"
                :aria-describedby="describedBy"
                @change="elegirFotos"
            />
        </CampoFormulario>

        <div class="flex justify-end">
            <Button
                type="submit"
                :disabled="
                    formulario.processing || lineasSeleccionadas.length === 0
                "
            >
                {{ textoEnviar }}
            </Button>
        </div>
    </form>
</template>
