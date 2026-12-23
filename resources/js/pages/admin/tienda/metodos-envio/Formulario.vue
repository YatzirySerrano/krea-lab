<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    create,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/tienda/metodos-envio';
import type { BreadcrumbItem, OpcionSelector } from '@/types';

type TarifaEdicion = {
    id: number | null;
    peso_minimo_gramos: string;
    peso_maximo_gramos: string;
    importe_minimo: string;
    importe_maximo: string;
    costo: string;
    dias_entrega_minimo: string;
    dias_entrega_maximo: string;
    activo: boolean;
};

type ZonaEdicion = {
    id: number | null;
    nombre: string;
    cobertura_nacional: boolean;
    rangos: string;
    prioridad: string;
    activo: boolean;
    tarifas: TarifaEdicion[];
};

type MetodoServidor = {
    id: number;
    nombre: string;
    clave: string;
    tipo: string;
    descripcion: string | null;
    instrucciones: string | null;
    envio_gratis_desde_centavos: number | null;
    impuesto_id: number | null;
    activo: boolean;
    orden: number;
    zonas: {
        id: number;
        nombre: string;
        cobertura_nacional: boolean;
        rangos_codigo_postal: { desde: string; hasta: string }[];
        prioridad: number;
        activo: boolean;
        tarifas: {
            id: number;
            peso_minimo_gramos: string | null;
            peso_maximo_gramos: string | null;
            importe_minimo_centavos: number | null;
            importe_maximo_centavos: number | null;
            costo_centavos: number;
            dias_entrega_minimo: number | null;
            dias_entrega_maximo: number | null;
            activo: boolean;
        }[];
    }[];
};

/**
 * Método de envío con zonas y tarifas. Importes en pesos en pantalla y centavos al servidor (conversión de texto,
 * sin flotantes). Rangos de códigos postales como «01000-16999, 50000-57999».
 */
const props = defineProps<{
    metodo: MetodoServidor | null;
    tipos: OpcionSelector[];
    impuestos: OpcionSelector[];
}>();

defineOptions({
    layout: (p: { metodo: { id: number; nombre: string } | null }) => ({
        breadcrumbs: (p.metodo
            ? [
                  { title: 'Métodos de envío', href: index() },
                  { title: p.metodo.nombre, href: edit(p.metodo.id) },
              ]
            : [
                  { title: 'Métodos de envío', href: index() },
                  { title: 'Nuevo método', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

function centavosATexto(centavos: number | null): string {
    if (centavos === null) {
        return '';
    }

    const pesos = Math.trunc(centavos / 100);
    const resto = String(Math.abs(centavos % 100)).padStart(2, '0');

    return `${pesos}.${resto}`;
}

/** Pesos (texto) → centavos sin aritmética de punto flotante. */
function textoACentavos(texto: string): number | null {
    const limpio = texto.trim().replace(/[$,\s]/g, '');

    if (limpio === '') {
        return null;
    }

    const coincidencia = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(limpio);

    if (!coincidencia) {
        return Number.NaN;
    }

    return (
        Number(coincidencia[1]) * 100 +
        Number((coincidencia[2] ?? '').padEnd(2, '0'))
    );
}

function entero(texto: string): number | null {
    return texto.trim() === '' ? null : Number(texto);
}

const form = useForm({
    nombre: props.metodo?.nombre ?? '',
    clave: props.metodo?.clave ?? '',
    tipo: props.metodo?.tipo ?? 'paqueteria',
    descripcion: props.metodo?.descripcion ?? '',
    instrucciones: props.metodo?.instrucciones ?? '',
    envio_gratis_desde: centavosATexto(
        props.metodo?.envio_gratis_desde_centavos ?? null,
    ),
    impuesto_id: props.metodo?.impuesto_id?.toString() ?? '',
    activo: props.metodo?.activo ?? false,
    orden: String(props.metodo?.orden ?? 0),
    zonas: (props.metodo?.zonas ?? []).map((zona): ZonaEdicion => ({
        id: zona.id,
        nombre: zona.nombre,
        cobertura_nacional: zona.cobertura_nacional,
        rangos: zona.rangos_codigo_postal
            .map((r) => `${r.desde}-${r.hasta}`)
            .join(', '),
        prioridad: String(zona.prioridad),
        activo: zona.activo,
        tarifas: zona.tarifas.map((t) => ({
            id: t.id,
            peso_minimo_gramos: t.peso_minimo_gramos ?? '',
            peso_maximo_gramos: t.peso_maximo_gramos ?? '',
            importe_minimo: centavosATexto(t.importe_minimo_centavos),
            importe_maximo: centavosATexto(t.importe_maximo_centavos),
            costo: centavosATexto(t.costo_centavos),
            dias_entrega_minimo: t.dias_entrega_minimo?.toString() ?? '',
            dias_entrega_maximo: t.dias_entrega_maximo?.toString() ?? '',
            activo: t.activo,
        })),
    })),
});

function tarifaVacia(): TarifaEdicion {
    return {
        id: null,
        peso_minimo_gramos: '',
        peso_maximo_gramos: '',
        importe_minimo: '',
        importe_maximo: '',
        costo: '',
        dias_entrega_minimo: '',
        dias_entrega_maximo: '',
        activo: true,
    };
}

function agregarZona(): void {
    form.zonas.push({
        id: null,
        nombre: '',
        cobertura_nacional: false,
        rangos: '',
        prioridad: '0',
        activo: true,
        tarifas: [tarifaVacia()],
    });
}

function rangos(texto: string): { desde: string; hasta: string }[] {
    return texto
        .split(',')
        .map((parte) => parte.trim())
        .filter(Boolean)
        .map((parte) => {
            const [desde, hasta] = parte.split('-').map((v) => v.trim());

            return { desde: desde ?? '', hasta: hasta ?? desde ?? '' };
        });
}

function error(campo: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[campo];
}

function guardar(): void {
    form.transform((datos) => ({
        nombre: datos.nombre,
        clave: datos.clave,
        tipo: datos.tipo,
        descripcion: datos.descripcion || null,
        instrucciones: datos.instrucciones || null,
        envio_gratis_desde_centavos: textoACentavos(datos.envio_gratis_desde),
        impuesto_id: datos.impuesto_id || null,
        activo: datos.activo,
        orden: entero(datos.orden) ?? 0,
        zonas:
            datos.tipo === 'paqueteria'
                ? datos.zonas.map((zona) => ({
                      id: zona.id,
                      nombre: zona.nombre,
                      cobertura_nacional: zona.cobertura_nacional,
                      rangos_codigo_postal: zona.cobertura_nacional
                          ? []
                          : rangos(zona.rangos),
                      prioridad: entero(zona.prioridad) ?? 0,
                      activo: zona.activo,
                      tarifas: zona.tarifas.map((t) => ({
                          id: t.id,
                          peso_minimo_gramos: t.peso_minimo_gramos || null,
                          peso_maximo_gramos: t.peso_maximo_gramos || null,
                          importe_minimo_centavos: textoACentavos(
                              t.importe_minimo,
                          ),
                          importe_maximo_centavos: textoACentavos(
                              t.importe_maximo,
                          ),
                          costo_centavos: textoACentavos(t.costo),
                          dias_entrega_minimo: entero(t.dias_entrega_minimo),
                          dias_entrega_maximo: entero(t.dias_entrega_maximo),
                          activo: t.activo,
                      })),
                  }))
                : [],
    })).submit(props.metodo ? update(props.metodo.id) : store(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head
        :title="metodo ? `Editar ${metodo.nombre}` : 'Nuevo método de envío'"
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                metodo ? `Editar ${metodo.nombre}` : 'Nuevo método de envío'
            "
        />

        <form
            class="flex max-w-5xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-metodo">
                <h2 id="seccion-metodo" :class="claseTituloSeccion">Método</h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre visible"
                        :error="form.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="form.nombre"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Clave"
                        ayuda="Minúsculas, números y guion bajo."
                        :error="form.errors.clave"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="form.clave"
                            maxlength="40"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Tipo"
                        :error="form.errors.tipo"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.tipo"
                            :opciones="tipos"
                            etiqueta="Tipo"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Impuesto del cargo de envío"
                        :error="form.errors.impuesto_id"
                        opcional
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.impuesto_id"
                            :opciones="impuestos"
                            etiqueta="Impuesto"
                            texto-todos="Sin impuesto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="form.tipo === 'paqueteria'"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Envío gratis desde (MXN)"
                        :error="error('envio_gratis_desde_centavos')"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="form.envio_gratis_desde"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="form.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model="form.orden"
                            inputmode="numeric"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        class="sm:col-span-2"
                        etiqueta="Descripción para el cliente"
                        :error="form.errors.descripcion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="form.descripcion"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        class="sm:col-span-2"
                        etiqueta="Instrucciones (p. ej. horario y dirección de recolección)"
                        :error="form.errors.instrucciones"
                        opcional
                    >
                        <textarea
                            :id="id"
                            v-model="form.instrucciones"
                            rows="3"
                            maxlength="1000"
                            class="rounded-md border bg-background px-3 py-2 text-compacto"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox v-model="form.activo" />
                        Disponible en la tienda
                    </label>
                    <p
                        v-if="error('zonas')"
                        class="text-compacto text-destructive sm:col-span-2"
                    >
                        {{ error('zonas') }}
                    </p>
                </div>
            </section>

            <template v-if="form.tipo === 'paqueteria'">
                <section
                    v-for="(zona, z) in form.zonas"
                    :key="z"
                    :class="claseSeccion"
                    :aria-label="`Zona ${z + 1}`"
                >
                    <div
                        :class="[
                            claseTituloSeccion,
                            'flex items-center justify-between',
                        ]"
                    >
                        <span>Zona {{ z + 1 }}</span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="form.zonas.splice(z, 1)"
                            ><Trash2 /> Quitar zona</Button
                        >
                    </div>
                    <div class="grid gap-4 p-4 sm:grid-cols-3">
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Nombre"
                            :error="error(`zonas.${z}.nombre`)"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="zona.nombre"
                                maxlength="120"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            class="sm:col-span-2"
                            etiqueta="Códigos postales"
                            ayuda="Rangos separados por coma: 01000-16999, 50000"
                            :error="error(`zonas.${z}.rangos_codigo_postal`)"
                        >
                            <Input
                                :id="id"
                                v-model="zona.rangos"
                                :disabled="zona.cobertura_nacional"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <label class="flex items-center gap-2 text-compacto"
                            ><Checkbox v-model="zona.cobertura_nacional" />
                            Cobertura nacional</label
                        >
                        <label class="flex items-center gap-2 text-compacto"
                            ><Checkbox v-model="zona.activo" /> Zona
                            activa</label
                        >
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Prioridad"
                            ayuda="Menor = se evalúa primero."
                        >
                            <Input
                                :id="id"
                                v-model="zona.prioridad"
                                inputmode="numeric"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </div>
                    <div class="overflow-x-auto border-t">
                        <table class="w-full text-compacto">
                            <caption class="sr-only">
                                Tarifas de la zona
                                {{ z + 1 }}
                            </caption>
                            <thead>
                                <tr class="text-left text-muted-foreground">
                                    <th class="px-2 py-1.5 font-medium">
                                        Peso mín. (g)
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Peso máx. (g)
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Importe mín.
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Importe máx.
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Costo
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Días mín.
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Días máx.
                                    </th>
                                    <th class="px-2 py-1.5 font-medium">
                                        Activa
                                    </th>
                                    <th class="px-2 py-1.5">
                                        <span class="sr-only">Acciones</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(tarifa, t) in zona.tarifas"
                                    :key="t"
                                    class="border-t align-top"
                                >
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.peso_minimo_gramos"
                                            inputmode="decimal"
                                            aria-label="Peso mínimo en gramos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.peso_maximo_gramos"
                                            inputmode="decimal"
                                            aria-label="Peso máximo en gramos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.importe_minimo"
                                            inputmode="decimal"
                                            aria-label="Importe mínimo en pesos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.importe_maximo"
                                            inputmode="decimal"
                                            aria-label="Importe máximo en pesos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.costo"
                                            inputmode="decimal"
                                            aria-label="Costo en pesos"
                                            :class="claseInput"
                                        />
                                        <p
                                            v-if="
                                                error(
                                                    `zonas.${z}.tarifas.${t}.costo_centavos`,
                                                )
                                            "
                                            class="text-destructive"
                                        >
                                            {{
                                                error(
                                                    `zonas.${z}.tarifas.${t}.costo_centavos`,
                                                )
                                            }}
                                        </p>
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.dias_entrega_minimo"
                                            inputmode="numeric"
                                            aria-label="Días de entrega mínimos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Input
                                            v-model="tarifa.dias_entrega_maximo"
                                            inputmode="numeric"
                                            aria-label="Días de entrega máximos"
                                            :class="claseInput"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Checkbox
                                            v-model="tarifa.activo"
                                            aria-label="Tarifa activa"
                                        />
                                    </td>
                                    <td class="px-2 py-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            aria-label="Quitar tarifa"
                                            @click="zona.tarifas.splice(t, 1)"
                                            ><Trash2
                                        /></Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="p-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="zona.tarifas.push(tarifaVacia())"
                                ><Plus /> Agregar tarifa</Button
                            >
                        </div>
                    </div>
                </section>
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="agregarZona"
                        ><Plus /> Agregar zona</Button
                    >
                </div>
            </template>

            <div class="flex justify-end">
                <Button type="submit" size="sm" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    Guardar
                </Button>
            </div>
        </form>
    </div>
</template>
