<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { PenLine, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { PATRON_PESOS } from '@/components/catalogo/importes';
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
import { Textarea } from '@/components/ui/textarea';
import {
    destroy,
    store,
    update,
} from '@/routes/admin/catalogo/productos/personalizacion';
import type { ColumnaTabla } from '@/types';
import type { OpcionEnum, OpcionPersonalizacion } from '@/types/catalogo';

type ValorEditable = {
    id: number | null;
    valor: string;
    color_hex: string;
    costo_adicional: string;
};

const props = defineProps<{
    productoId: number;
    opciones: OpcionPersonalizacion[];
    tipos: OpcionEnum[];
    puedeEditar: boolean;
    puedeEditarPrecios: boolean;
}>();

const columnas: ColumnaTabla[] = [
    { clave: 'etiqueta', titulo: 'Opción' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'es_obligatoria', titulo: 'Obligatoria', ocultarEnMovil: true },
    { clave: 'costo_adicional', titulo: 'Cargo', alineacion: 'derecha' },
    {
        clave: 'dias_adicionales',
        titulo: 'Días extra',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
    ...(props.puedeEditar
        ? [
              {
                  clave: 'acciones',
                  titulo: '',
                  alineacion: 'derecha' as const,
                  ancho: '1%',
              },
          ]
        : []),
];

const dialogoAbierto = ref(false);
const opcionEditada = ref<OpcionPersonalizacion | null>(null);

const formulario = useForm({
    etiqueta: '',
    tipo: 'texto',
    es_obligatoria: false,
    max_caracteres: '' as string | number,
    costo_adicional: '',
    dias_adicionales: 0,
    instrucciones: '',
    orden: 0,
    activo: true,
    valores: [] as ValorEditable[],
});

const usaValores = computed(
    () => formulario.tipo === 'seleccion' || formulario.tipo === 'color',
);
const usaMaximo = computed(
    () => formulario.tipo === 'texto' || formulario.tipo === 'texto_largo',
);

function abrir(opcion: OpcionPersonalizacion | null): void {
    opcionEditada.value = opcion;
    formulario.clearErrors();
    formulario.etiqueta = opcion?.etiqueta ?? '';
    formulario.tipo = opcion?.tipo ?? 'texto';
    formulario.es_obligatoria = opcion?.es_obligatoria ?? false;
    formulario.max_caracteres = opcion?.max_caracteres ?? '';
    formulario.costo_adicional = opcion?.costo_adicional ?? '';
    formulario.dias_adicionales = opcion?.dias_adicionales ?? 0;
    formulario.instrucciones = opcion?.instrucciones ?? '';
    formulario.orden = opcion?.orden ?? props.opciones.length;
    formulario.activo = opcion?.activo ?? true;
    formulario.valores = (opcion?.valores ?? []).map((valor) => ({
        id: valor.id,
        valor: valor.valor,
        color_hex: valor.color_hex ?? '',
        costo_adicional: valor.costo_adicional ?? '',
    }));
    dialogoAbierto.value = true;
}

function agregarValor(): void {
    formulario.valores = [
        ...formulario.valores,
        { id: null, valor: '', color_hex: '', costo_adicional: '' },
    ];
}

function quitarValor(indice: number): void {
    formulario.valores = formulario.valores.filter((_, i) => i !== indice);
}

function errorValor(indice: number, campo: string): string | undefined {
    return (formulario.errors as Record<string, string | undefined>)[
        `valores.${indice}.${campo}`
    ];
}

function guardar(): void {
    const opcion = opcionEditada.value;

    formulario
        .transform((datos) => {
            const { costo_adicional, valores, ...resto } = datos;

            return {
                ...resto,
                ...(props.puedeEditarPrecios ? { costo_adicional } : {}),
                valores: usaValores.value
                    ? valores.map((valor) => ({
                          id: valor.id,
                          valor: valor.valor,
                          color_hex: valor.color_hex,
                          ...(props.puedeEditarPrecios
                              ? { costo_adicional: valor.costo_adicional }
                              : {}),
                      }))
                    : [],
            };
        })
        .submit(
            opcion
                ? update({ producto: props.productoId, opcion: opcion.id })
                : store(props.productoId),
            {
                preserveScroll: true,
                onSuccess: () => {
                    dialogoAbierto.value = false;
                },
            },
        );
}

const porEliminar = ref<OpcionPersonalizacion | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(opcion: OpcionPersonalizacion): void {
    porEliminar.value = opcion;
    confirmacionAbierta.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(
        destroy({ producto: props.productoId, opcion: porEliminar.value.id }),
        {
            preserveScroll: true,
            onStart: () => {
                eliminando.value = true;
            },
            onFinish: () => {
                eliminando.value = false;
                confirmacionAbierta.value = false;
            },
        },
    );
}
</script>

<template>
    <section
        class="rounded-md border bg-surface"
        aria-labelledby="titulo-personalizacion"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <div>
                <h2
                    id="titulo-personalizacion"
                    class="text-compacto font-medium"
                >
                    Personalización
                </h2>
                <p class="text-xs text-muted-foreground">
                    Datos que el cliente captura al comprar (nombre a grabar,
                    color, archivo…), con su cargo y días adicionales.
                </p>
            </div>
            <Button
                v-if="puedeEditar"
                type="button"
                size="sm"
                variant="outline"
                @click="abrir(null)"
            >
                <Plus />
                Agregar opción
            </Button>
        </div>
        <DataTable
            :columnas="columnas"
            :filas="opciones"
            etiqueta="Opciones de personalización"
        >
            <template #celda-etiqueta="{ fila }">
                <span class="whitespace-normal">{{ fila.etiqueta }}</span>
                <span
                    v-if="fila.valores.length > 0"
                    class="block text-xs whitespace-normal text-muted-foreground"
                    >{{
                        fila.valores.map((valor) => valor.valor).join(', ')
                    }}</span
                >
            </template>
            <template #celda-es_obligatoria="{ fila }">
                {{ fila.es_obligatoria ? 'Sí' : 'No' }}
            </template>
            <template #celda-costo_adicional="{ fila }">
                {{
                    fila.costo_adicional && fila.costo_adicional !== '0.00'
                        ? `$${fila.costo_adicional}`
                        : '—'
                }}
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
                        @click="abrir(fila)"
                    >
                        Editar
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                        :aria-label="`Eliminar ${fila.etiqueta}`"
                        @click="pedirEliminacion(fila)"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </template>
            <template #vacio>
                <EstadoVacio
                    :icono="PenLine"
                    titulo="Sin opciones de personalización"
                    descripcion="El producto se vende tal cual."
                />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            opcionEditada
                                ? `Editar «${opcionEditada.etiqueta}»`
                                : 'Agregar opción de personalización'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Los cargos se capturan en pesos con hasta dos decimales.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-personalizacion"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Etiqueta"
                        :error="formulario.errors.etiqueta"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.etiqueta"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.tipo"
                            :opciones="tipos"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="usaMaximo"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Máximo de caracteres"
                        :error="formulario.errors.max_caracteres"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.max_caracteres"
                            type="number"
                            min="1"
                            max="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-32 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="puedeEditarPrecios"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Cargo adicional (MXN)"
                        :error="formulario.errors.costo_adicional"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.costo_adicional"
                            inputmode="decimal"
                            :pattern="PATRON_PESOS"
                            placeholder="0.00"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-40 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Días adicionales de fabricación"
                        :error="formulario.errors.dias_adicionales"
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.dias_adicionales"
                            type="number"
                            min="0"
                            max="365"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-32 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formulario.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Instrucciones para el cliente"
                        :error="formulario.errors.instrucciones"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.instrucciones"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <div class="flex flex-wrap gap-x-6 gap-y-2 sm:col-span-2">
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formulario.es_obligatoria" />
                            Obligatoria
                        </label>
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formulario.activo" />
                            Activa
                        </label>
                    </div>

                    <fieldset
                        v-if="usaValores"
                        class="flex flex-col gap-2 sm:col-span-2"
                    >
                        <legend class="mb-1 text-compacto font-medium">
                            Valores
                            <span
                                v-if="formulario.tipo === 'color'"
                                class="text-xs font-normal text-muted-foreground"
                                >(sin valores, el cliente elige cualquier
                                color)</span
                            >
                        </legend>
                        <InputError :message="formulario.errors.valores" />
                        <div
                            v-for="(valor, indice) in formulario.valores"
                            :key="valor.id ?? `nuevo-${indice}`"
                            class="grid grid-cols-[1fr_auto] items-start gap-2 sm:grid-cols-[1fr_8rem_8rem_auto]"
                        >
                            <div>
                                <Input
                                    v-model="valor.valor"
                                    maxlength="120"
                                    placeholder="Valor"
                                    :aria-label="`Valor ${indice + 1}`"
                                    :aria-invalid="
                                        errorValor(indice, 'valor')
                                            ? true
                                            : undefined
                                    "
                                    class="h-8 md:text-compacto"
                                />
                                <InputError
                                    :message="errorValor(indice, 'valor')"
                                />
                            </div>
                            <div v-if="formulario.tipo === 'color'">
                                <Input
                                    v-model="valor.color_hex"
                                    maxlength="7"
                                    placeholder="#RRGGBB"
                                    :aria-label="`Color del valor ${indice + 1}`"
                                    class="h-8 font-mono md:text-compacto"
                                />
                                <InputError
                                    :message="errorValor(indice, 'color_hex')"
                                />
                            </div>
                            <div v-else class="hidden sm:block" />
                            <div v-if="puedeEditarPrecios">
                                <Input
                                    v-model="valor.costo_adicional"
                                    inputmode="decimal"
                                    placeholder="Cargo 0.00"
                                    :aria-label="`Cargo del valor ${indice + 1}`"
                                    class="h-8 text-right tabular-nums md:text-compacto"
                                />
                                <InputError
                                    :message="
                                        errorValor(indice, 'costo_adicional')
                                    "
                                />
                            </div>
                            <div v-else class="hidden sm:block" />
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-8"
                                :aria-label="`Quitar valor ${indice + 1}`"
                                @click="quitarValor(indice)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="agregarValor"
                            >
                                <Plus />
                                Agregar valor
                            </Button>
                        </div>
                    </fieldset>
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
                        form="formulario-personalizacion"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar opción
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            :titulo="
                porEliminar
                    ? `¿Eliminar «${porEliminar.etiqueta}»?`
                    : '¿Eliminar la opción?'
            "
            descripcion="Se eliminan la opción y todos sus valores."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </section>
</template>
