<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Layers, Plus, Wand2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import {
    formatearCentavos,
    PATRON_PESOS,
} from '@/components/catalogo/importes';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { atributos as rutaAtributos } from '@/routes/admin/catalogo/productos';
import {
    generar,
    store,
    update,
} from '@/routes/admin/catalogo/productos/variantes';
import type { ColumnaTabla } from '@/types';
import type {
    AtributoProducto,
    OpcionSimple,
    PermisosProducto,
    RegistroHistorialPrecio,
    Variante,
} from '@/types/catalogo';

const props = defineProps<{
    productoId: number;
    variantes: Variante[];
    atributosProducto: AtributoProducto[];
    atributosCatalogo: OpcionSimple[];
    atributosSeleccionados: number[];
    historial: RegistroHistorialPrecio[];
    permisos: PermisosProducto;
}>();

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'sku', titulo: 'SKU' },
    { clave: 'nombre', titulo: 'Variante' },
    { clave: 'precio_centavos', titulo: 'Precio', alineacion: 'derecha' },
    ...(props.permisos.costos
        ? [
              {
                  clave: 'costo_estimado',
                  titulo: 'Costo est.',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'inventario', titulo: 'Inventario', ocultarEnMovil: true },
    { clave: 'activo', titulo: 'Estado' },
    ...(props.permisos.editar
        ? [
              {
                  clave: 'acciones',
                  titulo: '',
                  alineacion: 'derecha' as const,
                  ancho: '1%',
              },
          ]
        : []),
]);

const columnasHistorial = computed<ColumnaTabla[]>(() => [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'sku', titulo: 'SKU' },
    {
        clave: 'precio_anterior_centavos',
        titulo: 'Precio anterior',
        alineacion: 'derecha',
    },
    {
        clave: 'precio_nuevo_centavos',
        titulo: 'Precio nuevo',
        alineacion: 'derecha',
    },
    ...(props.permisos.costos
        ? [
              {
                  clave: 'costo_nuevo_centavos',
                  titulo: 'Costo est.',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'usuario', titulo: 'Usuario', ocultarEnMovil: true },
]);

/* Atributos del producto */
const formularioAtributos = useForm({
    atributos: [...props.atributosSeleccionados],
});

watch(
    () => props.atributosSeleccionados,
    (seleccion) => {
        formularioAtributos.defaults({ atributos: [...seleccion] });
        formularioAtributos.reset();
    },
);

function alternarAtributo(
    id: number,
    marcado: boolean | 'indeterminate',
): void {
    formularioAtributos.atributos =
        marcado === true
            ? [...formularioAtributos.atributos, id]
            : formularioAtributos.atributos.filter((actual) => actual !== id);
}

function guardarAtributos(): void {
    formularioAtributos.submit(rutaAtributos(props.productoId), {
        preserveScroll: true,
    });
}

/* Generador de combinaciones */
const formularioGenerar = useForm({ valores: [] as number[] });

function alternarValorGenerador(
    id: number,
    marcado: boolean | 'indeterminate',
): void {
    formularioGenerar.valores =
        marcado === true
            ? [...formularioGenerar.valores, id]
            : formularioGenerar.valores.filter((actual) => actual !== id);
}

const combinacionesPrevistas = computed(() => {
    const grupos = props.atributosProducto
        .map(
            (atributo) =>
                atributo.valores.filter((valor) =>
                    formularioGenerar.valores.includes(valor.id),
                ).length,
        )
        .filter((cantidad) => cantidad > 0);

    return grupos.length === 0
        ? 0
        : grupos.reduce((total, cantidad) => total * cantidad, 1);
});

function generarCombinaciones(): void {
    formularioGenerar.submit(generar(props.productoId), {
        preserveScroll: true,
        onSuccess: () => formularioGenerar.reset(),
    });
}

/* Alta y edición de variantes */
const dialogoAbierto = ref(false);
const varianteEditada = ref<Variante | null>(null);

const formularioVariante = useForm({
    sku: '',
    codigo_barras: '',
    nombre: '',
    precio: '',
    precio_comparacion: '',
    costo_estimado: '',
    peso_gramos: '',
    largo_mm: '',
    ancho_mm: '',
    alto_mm: '',
    orden: 0,
    activo: true,
    es_predeterminada: false,
    controla_inventario: false,
    valoresPorAtributo: {} as Record<number, string>,
});

function abrirVariante(variante: Variante | null): void {
    varianteEditada.value = variante;
    formularioVariante.clearErrors();
    formularioVariante.sku = variante?.sku ?? '';
    formularioVariante.codigo_barras = variante?.codigo_barras ?? '';
    formularioVariante.nombre = variante?.nombre ?? '';
    formularioVariante.precio = variante?.precio ?? '';
    formularioVariante.precio_comparacion = variante?.precio_comparacion ?? '';
    formularioVariante.costo_estimado = variante?.costo_estimado ?? '';
    formularioVariante.peso_gramos = variante?.peso_gramos ?? '';
    formularioVariante.largo_mm = variante?.largo_mm ?? '';
    formularioVariante.ancho_mm = variante?.ancho_mm ?? '';
    formularioVariante.alto_mm = variante?.alto_mm ?? '';
    formularioVariante.orden = variante?.orden ?? 0;
    formularioVariante.activo = variante?.activo ?? true;
    formularioVariante.es_predeterminada = variante?.es_predeterminada ?? false;
    formularioVariante.controla_inventario =
        variante?.controla_inventario ?? false;
    formularioVariante.valoresPorAtributo = Object.fromEntries(
        props.atributosProducto.map((atributo) => [
            atributo.id,
            String(
                variante?.valores.find(
                    (valor) => valor.atributo_id === atributo.id,
                )?.id ?? '',
            ),
        ]),
    );
    dialogoAbierto.value = true;
}

function guardarVariante(): void {
    const variante = varianteEditada.value;

    formularioVariante
        .transform((datos) => {
            const {
                precio,
                precio_comparacion,
                costo_estimado,
                valoresPorAtributo,
                ...resto
            } = datos;

            return {
                ...resto,
                valores: Object.values(valoresPorAtributo)
                    .filter((valor) => valor !== '')
                    .map(Number),
                ...(props.permisos.precios
                    ? { precio, precio_comparacion }
                    : {}),
                ...(props.permisos.costos ? { costo_estimado } : {}),
            };
        })
        .submit(
            variante
                ? update({ producto: props.productoId, variante: variante.id })
                : store(props.productoId),
            {
                preserveScroll: true,
                onSuccess: () => {
                    dialogoAbierto.value = false;
                },
            },
        );
}

function alternarActivo(variante: Variante): void {
    router.visit(
        update({ producto: props.productoId, variante: variante.id }),
        {
            data: { activo: !variante.activo },
            preserveScroll: true,
        },
    );
}

function descripcionValores(variante: Variante): string {
    return variante.valores.map((valor) => valor.valor).join(' / ');
}

const errorValores = computed(
    () =>
        (formularioVariante.errors as Record<string, string | undefined>)
            .valores,
);

const errorControlInventario = computed(
    () => formularioVariante.errors.controla_inventario,
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <section
            class="rounded-md border bg-surface"
            aria-labelledby="titulo-variantes"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
            >
                <div>
                    <h2 id="titulo-variantes" class="text-compacto font-medium">
                        Variantes
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Precio, SKU, medidas e inventario de cada variante. Los
                        cambios de precio quedan en el historial.
                    </p>
                </div>
                <Button
                    v-if="permisos.editar"
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="abrirVariante(null)"
                >
                    <Plus />
                    Agregar variante
                </Button>
            </div>
            <DataTable
                :columnas="columnas"
                :filas="variantes"
                etiqueta="Variantes del producto"
            >
                <template #celda-sku="{ fila }">
                    <span class="font-mono text-xs">{{ fila.sku }}</span>
                    <span
                        v-if="fila.codigo_barras"
                        class="block font-mono text-2xs text-muted-foreground"
                        >{{ fila.codigo_barras }}</span
                    >
                    <span
                        v-if="fila.es_predeterminada"
                        class="block text-2xs text-muted-foreground"
                        >Predeterminada</span
                    >
                </template>
                <template #celda-nombre="{ fila }">
                    <span class="whitespace-normal">{{
                        fila.nombre || descripcionValores(fila) || '—'
                    }}</span>
                    <span
                        v-if="fila.nombre && fila.valores.length > 0"
                        class="block text-xs text-muted-foreground"
                        >{{ descripcionValores(fila) }}</span
                    >
                </template>
                <template #celda-precio_centavos="{ fila }">
                    {{ formatearCentavos(fila.precio_centavos) }}
                </template>
                <template #celda-costo_estimado="{ fila }">
                    {{ fila.costo_estimado ? `$${fila.costo_estimado}` : '—' }}
                </template>
                <template #celda-inventario="{ fila }">
                    <span
                        :class="
                            fila.controla_inventario
                                ? 'text-foreground'
                                : 'text-muted-foreground'
                        "
                        >{{
                            fila.controla_inventario
                                ? 'Controlado'
                                : 'Sin control'
                        }}</span
                    >
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activa' : 'Inactiva'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirVariante(fila)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="!fila.es_predeterminada"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="alternarActivo(fila)"
                        >
                            {{ fila.activo ? 'Desactivar' : 'Activar' }}
                        </Button>
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Layers"
                        titulo="El producto no tiene variantes"
                    />
                </template>
            </DataTable>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="titulo-atributos"
            >
                <div class="border-b px-4 py-2.5">
                    <h2 id="titulo-atributos" class="text-compacto font-medium">
                        Atributos que definen variantes
                    </h2>
                </div>
                <div class="flex flex-col gap-3 p-4">
                    <p
                        v-if="atributosCatalogo.length === 0"
                        class="text-compacto text-muted-foreground"
                    >
                        No hay atributos en el catálogo. Créalos en Catálogo ›
                        Atributos.
                    </p>
                    <fieldset
                        v-else
                        class="flex flex-wrap gap-x-5 gap-y-2"
                        :disabled="!permisos.editar"
                    >
                        <legend class="sr-only">Atributos del producto</legend>
                        <label
                            v-for="atributo in atributosCatalogo"
                            :key="atributo.id"
                            class="flex items-center gap-2 text-compacto"
                        >
                            <Checkbox
                                :model-value="
                                    formularioAtributos.atributos.includes(
                                        atributo.id,
                                    )
                                "
                                :disabled="!permisos.editar"
                                @update:model-value="
                                    (marcado) =>
                                        alternarAtributo(atributo.id, marcado)
                                "
                            />
                            {{ atributo.nombre }}
                        </label>
                    </fieldset>
                    <InputError
                        :message="formularioAtributos.errors.atributos"
                    />
                    <div v-if="permisos.editar && atributosCatalogo.length > 0">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="
                                formularioAtributos.processing ||
                                !formularioAtributos.isDirty
                            "
                            @click="guardarAtributos"
                        >
                            <Spinner v-if="formularioAtributos.processing" />
                            Guardar atributos
                        </Button>
                    </div>
                </div>
            </section>

            <section
                v-if="permisos.editar"
                class="rounded-md border bg-surface"
                aria-labelledby="titulo-generar"
            >
                <div class="border-b px-4 py-2.5">
                    <h2 id="titulo-generar" class="text-compacto font-medium">
                        Generar combinaciones
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Crea una variante por cada combinación que aún no existe
                        (las variantes sin valores reciben las primeras). Copian
                        el precio y las medidas de la predeterminada.
                    </p>
                </div>
                <div class="flex flex-col gap-3 p-4">
                    <p
                        v-if="atributosProducto.length === 0"
                        class="text-compacto text-muted-foreground"
                    >
                        Asigna atributos al producto y guárdalos para elegir sus
                        valores.
                    </p>
                    <fieldset
                        v-for="atributo in atributosProducto"
                        :key="atributo.id"
                        class="flex flex-col gap-1.5"
                    >
                        <legend
                            class="text-xs font-medium text-muted-foreground"
                        >
                            {{ atributo.nombre }}
                        </legend>
                        <p
                            v-if="atributo.valores.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            Sin valores registrados.
                        </p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                            <label
                                v-for="valor in atributo.valores"
                                :key="valor.id"
                                class="flex items-center gap-2 text-compacto"
                            >
                                <Checkbox
                                    :model-value="
                                        formularioGenerar.valores.includes(
                                            valor.id,
                                        )
                                    "
                                    @update:model-value="
                                        (marcado) =>
                                            alternarValorGenerador(
                                                valor.id,
                                                marcado,
                                            )
                                    "
                                />
                                <span
                                    v-if="valor.color_hex"
                                    class="size-3 rounded-sm border"
                                    :style="{
                                        backgroundColor: valor.color_hex,
                                    }"
                                    aria-hidden="true"
                                />
                                {{ valor.valor }}
                            </label>
                        </div>
                    </fieldset>
                    <InputError :message="formularioGenerar.errors.valores" />
                    <div
                        v-if="atributosProducto.length > 0"
                        class="flex items-center gap-3"
                    >
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="
                                formularioGenerar.processing ||
                                combinacionesPrevistas === 0
                            "
                            @click="generarCombinaciones"
                        >
                            <Spinner v-if="formularioGenerar.processing" />
                            <Wand2 v-else />
                            Generar
                        </Button>
                        <span
                            class="text-xs text-muted-foreground"
                            data-numerico
                            >{{ combinacionesPrevistas }}
                            {{
                                combinacionesPrevistas === 1
                                    ? 'combinación'
                                    : 'combinaciones'
                            }}</span
                        >
                    </div>
                </div>
            </section>
        </div>

        <section
            class="rounded-md border bg-surface"
            aria-labelledby="titulo-historial"
        >
            <div class="border-b px-4 py-2.5">
                <h2 id="titulo-historial" class="text-compacto font-medium">
                    Historial de precios
                </h2>
                <p class="text-xs text-muted-foreground">
                    Últimos 50 cambios de precio{{
                        permisos.costos ? ' y costo estimado' : ''
                    }}. Registro de solo lectura.
                </p>
            </div>
            <DataTable
                :columnas="columnasHistorial"
                :filas="historial"
                etiqueta="Historial de precios"
                :altura-maxima="'20rem'"
                titulo-vacio="Sin cambios registrados"
            >
                <template #celda-sku="{ fila }">
                    <span class="font-mono text-xs">{{ fila.sku }}</span>
                </template>
                <template #celda-precio_anterior_centavos="{ fila }">
                    {{ formatearCentavos(fila.precio_anterior_centavos) }}
                </template>
                <template #celda-precio_nuevo_centavos="{ fila }">
                    {{ formatearCentavos(fila.precio_nuevo_centavos) }}
                </template>
                <template #celda-costo_nuevo_centavos="{ fila }">
                    {{ formatearCentavos(fila.costo_nuevo_centavos) }}
                </template>
            </DataTable>
        </section>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            varianteEditada
                                ? `Editar variante ${varianteEditada.sku}`
                                : 'Agregar variante'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Importes en pesos con hasta dos decimales; medidas en
                        gramos y milímetros.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-variante"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarVariante"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="SKU"
                        :error="formularioVariante.errors.sku"
                        :ayuda="
                            varianteEditada
                                ? undefined
                                : 'Vacío para generarlo automáticamente.'
                        "
                    >
                        <Input
                            :id="id"
                            v-model="formularioVariante.sku"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Código de barras"
                        :error="formularioVariante.errors.codigo_barras"
                        ayuda="EAN-13, UPC-A, EAN-8 o GTIN-14; se valida el dígito verificador."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioVariante.codigo_barras"
                            inputmode="numeric"
                            maxlength="20"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formularioVariante.errors.nombre"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioVariante.nombre"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>

                    <CampoFormulario
                        v-for="atributo in atributosProducto"
                        :key="atributo.id"
                        v-slot="{ id, invalido, describedBy }"
                        :etiqueta="atributo.nombre"
                        :error="errorValores"
                        opcional
                    >
                        <CampoSelect
                            :id="id"
                            v-model="
                                formularioVariante.valoresPorAtributo[
                                    atributo.id
                                ]
                            "
                            :opciones="
                                atributo.valores.map((valor) => ({
                                    valor: String(valor.id),
                                    etiqueta: valor.valor,
                                }))
                            "
                            texto-vacio="Sin valor"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>

                    <template v-if="permisos.precios">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Precio (MXN)"
                            :error="formularioVariante.errors.precio"
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.precio"
                                inputmode="decimal"
                                :pattern="PATRON_PESOS"
                                placeholder="0.00"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Precio de comparación (MXN)"
                            :error="
                                formularioVariante.errors.precio_comparacion
                            "
                            ayuda="Precio anterior que se muestra tachado."
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.precio_comparacion"
                                inputmode="decimal"
                                :pattern="PATRON_PESOS"
                                placeholder="0.00"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                    </template>
                    <p
                        v-else
                        class="text-xs text-muted-foreground sm:col-span-2"
                    >
                        No tienes permiso para modificar precios; las variantes
                        nuevas toman el precio de la predeterminada.
                    </p>
                    <CampoFormulario
                        v-if="permisos.costos"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Costo estimado (MXN)"
                        :error="formularioVariante.errors.costo_estimado"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioVariante.costo_estimado"
                            inputmode="decimal"
                            :pattern="PATRON_PESOS"
                            placeholder="0.00"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>

                    <div
                        class="grid grid-cols-2 gap-3 sm:col-span-2 sm:grid-cols-4"
                    >
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Peso (g)"
                            :error="formularioVariante.errors.peso_gramos"
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.peso_gramos"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Largo (mm)"
                            :error="formularioVariante.errors.largo_mm"
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.largo_mm"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Ancho (mm)"
                            :error="formularioVariante.errors.ancho_mm"
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.ancho_mm"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Alto (mm)"
                            :error="formularioVariante.errors.alto_mm"
                        >
                            <Input
                                :id="id"
                                v-model="formularioVariante.alto_mm"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                    </div>

                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formularioVariante.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioVariante.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>

                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox
                                v-model="formularioVariante.activo"
                                :disabled="varianteEditada?.es_predeterminada"
                            />
                            Activa (disponible para la venta)
                        </label>
                        <InputError
                            :message="formularioVariante.errors.activo"
                        />
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox
                                v-model="formularioVariante.es_predeterminada"
                                :disabled="varianteEditada?.es_predeterminada"
                            />
                            Variante predeterminada
                        </label>
                        <InputError
                            :message="
                                formularioVariante.errors.es_predeterminada
                            "
                        />
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox
                                v-model="formularioVariante.controla_inventario"
                                :disabled="varianteEditada?.tiene_movimientos"
                            />
                            Controlar existencias en inventario (piezas)
                        </label>
                        <p
                            v-if="varianteEditada?.tiene_movimientos"
                            class="text-xs text-muted-foreground"
                        >
                            Tiene movimientos de inventario; el control no se
                            puede desactivar.
                        </p>
                        <InputError :message="errorControlInventario" />
                    </div>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-variante"
                        size="sm"
                        :disabled="formularioVariante.processing"
                    >
                        <Spinner v-if="formularioVariante.processing" />
                        Guardar variante
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
