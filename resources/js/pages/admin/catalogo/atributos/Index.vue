<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, SlidersHorizontal, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { Button } from '@/components/ui/button';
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
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/catalogo/atributos';
import {
    destroy as destruirValor,
    store as guardarValorRuta,
    update as actualizarValorRuta,
} from '@/routes/admin/catalogo/atributos/valores';
import type {
    AtributoDetalle,
    OpcionEnum,
    ValorAtributoDetalle,
} from '@/types/catalogo';

defineProps<{
    atributos: AtributoDetalle[];
    tipos: OpcionEnum[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Atributos', href: index() }],
    },
});

const page = usePage();
const errores = computed(
    () => page.props.errors as Record<string, string | undefined>,
);
const errorGeneral = computed(
    () => errores.value.atributo ?? errores.value.valor,
);

/* Atributo */
const dialogoAtributo = ref(false);
const atributoEditado = ref<AtributoDetalle | null>(null);
const formularioAtributo = useForm({
    nombre: '',
    slug: '',
    tipo: 'seleccion',
    orden: 0,
});

function abrirAtributo(atributo: AtributoDetalle | null): void {
    atributoEditado.value = atributo;
    formularioAtributo.clearErrors();
    formularioAtributo.nombre = atributo?.nombre ?? '';
    formularioAtributo.slug = atributo?.slug ?? '';
    formularioAtributo.tipo = atributo?.tipo ?? 'seleccion';
    formularioAtributo.orden = atributo?.orden ?? 0;
    dialogoAtributo.value = true;
}

function guardarAtributo(): void {
    const atributo = atributoEditado.value;

    formularioAtributo.submit(atributo ? update(atributo.id) : store(), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAtributo.value = false;
        },
    });
}

/* Valor */
const dialogoValor = ref(false);
const atributoDelValor = ref<AtributoDetalle | null>(null);
const valorEditado = ref<ValorAtributoDetalle | null>(null);
const formularioValor = useForm({
    valor: '',
    slug: '',
    color_hex: '',
    orden: 0,
});

function abrirValor(
    atributo: AtributoDetalle,
    valor: ValorAtributoDetalle | null,
): void {
    atributoDelValor.value = atributo;
    valorEditado.value = valor;
    formularioValor.clearErrors();
    formularioValor.valor = valor?.valor ?? '';
    formularioValor.slug = valor?.slug ?? '';
    formularioValor.color_hex = valor?.color_hex ?? '';
    formularioValor.orden = valor?.orden ?? atributo.valores.length;
    dialogoValor.value = true;
}

function guardarValor(): void {
    const atributo = atributoDelValor.value;
    const valor = valorEditado.value;

    if (!atributo) {
        return;
    }

    formularioValor.submit(
        valor
            ? actualizarValorRuta({ atributo: atributo.id, valor: valor.id })
            : guardarValorRuta(atributo.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                dialogoValor.value = false;
            },
        },
    );
}

/* Eliminación */
type Eliminacion =
    | { tipo: 'atributo'; atributo: AtributoDetalle }
    | {
          tipo: 'valor';
          atributo: AtributoDetalle;
          valor: ValorAtributoDetalle;
      };

const porEliminar = ref<Eliminacion | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(eliminacion: Eliminacion): void {
    porEliminar.value = eliminacion;
    confirmacionAbierta.value = true;
}

const tituloEliminacion = computed(() => {
    const actual = porEliminar.value;

    if (!actual) {
        return '¿Eliminar?';
    }

    return actual.tipo === 'atributo'
        ? `¿Eliminar el atributo «${actual.atributo.nombre}»?`
        : `¿Eliminar el valor «${actual.valor.valor}»?`;
});

function eliminar(): void {
    const actual = porEliminar.value;

    if (!actual) {
        return;
    }

    router.visit(
        actual.tipo === 'atributo'
            ? destroy(actual.atributo.id)
            : destruirValor({
                  atributo: actual.atributo.id,
                  valor: actual.valor.id,
              }),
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
    <Head title="Atributos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Atributos"
            descripcion="Características que definen variantes (talla, color, material) y sus valores."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrirAtributo(null)">
                    <Plus />
                    Nuevo atributo
                </Button>
            </template>
        </PageHeader>

        <div class="flex max-w-5xl flex-col gap-4 px-4 py-4 md:px-6">
            <Aviso v-if="errorGeneral" tono="peligro">{{ errorGeneral }}</Aviso>

            <EstadoVacio
                v-if="atributos.length === 0"
                :icono="SlidersHorizontal"
                titulo="Aún no hay atributos"
                descripcion="Crea atributos para generar variantes de producto."
            />

            <section
                v-for="atributo in atributos"
                :key="atributo.id"
                class="rounded-md border bg-surface"
                :aria-labelledby="`atributo-${atributo.id}`"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b bg-surface-sunken px-4 py-2"
                >
                    <div class="min-w-0">
                        <h2
                            :id="`atributo-${atributo.id}`"
                            class="text-compacto font-medium"
                        >
                            {{ atributo.nombre }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ atributo.tipo_etiqueta }} ·
                            <span class="font-mono">{{ atributo.slug }}</span>
                            ·
                            {{
                                atributo.productos === 1
                                    ? '1 producto'
                                    : `${atributo.productos} productos`
                            }}
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirValor(atributo, null)"
                        >
                            <Plus />
                            Valor
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirAtributo(atributo)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="atributo.productos === 0"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                            :aria-label="`Eliminar ${atributo.nombre}`"
                            @click="
                                pedirEliminacion({ tipo: 'atributo', atributo })
                            "
                        >
                            <Trash2 />
                        </Button>
                    </div>
                </div>
                <p
                    v-if="atributo.valores.length === 0"
                    class="px-4 py-3 text-compacto text-muted-foreground"
                >
                    Sin valores.
                </p>
                <ul v-else class="divide-y">
                    <li
                        v-for="valor in atributo.valores"
                        :key="valor.id"
                        class="flex items-center gap-3 px-4 py-1.5 text-compacto"
                    >
                        <span
                            v-if="valor.color_hex"
                            class="size-4 shrink-0 rounded-sm border"
                            :style="{ backgroundColor: valor.color_hex }"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            {{ valor.valor }}
                            <span
                                class="ml-2 font-mono text-xs text-muted-foreground"
                                >{{ valor.color_hex ?? valor.slug }}</span
                            >
                        </span>
                        <span
                            class="text-xs text-muted-foreground"
                            data-numerico
                            >{{
                                valor.variantes === 1
                                    ? '1 variante'
                                    : `${valor.variantes} variantes`
                            }}</span
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirValor(atributo, valor)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="valor.variantes === 0"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                            :aria-label="`Eliminar ${valor.valor}`"
                            @click="
                                pedirEliminacion({
                                    tipo: 'valor',
                                    atributo,
                                    valor,
                                })
                            "
                        >
                            <Trash2 />
                        </Button>
                    </li>
                </ul>
            </section>
        </div>

        <Dialog v-model:open="dialogoAtributo">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            atributoEditado
                                ? `Editar «${atributoEditado.nombre}»`
                                : 'Nuevo atributo'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Los atributos de tipo color requieren un color en cada
                        valor.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-atributo"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardarAtributo"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formularioAtributo.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioAtributo.nombre"
                            maxlength="80"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Slug"
                        :error="formularioAtributo.errors.slug"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioAtributo.slug"
                            maxlength="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo"
                        :error="formularioAtributo.errors.tipo"
                        requerido
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formularioAtributo.tipo"
                            :opciones="tipos"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formularioAtributo.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioAtributo.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoAtributo = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-atributo"
                        size="sm"
                        :disabled="formularioAtributo.processing"
                    >
                        <Spinner v-if="formularioAtributo.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoValor">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            valorEditado
                                ? `Editar «${valorEditado.valor}»`
                                : `Nuevo valor de ${atributoDelValor?.nombre ?? ''}`
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El slug se genera del valor si lo dejas vacío.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-valor"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardarValor"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Valor"
                        :error="formularioValor.errors.valor"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioValor.valor"
                            maxlength="80"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Slug"
                        :error="formularioValor.errors.slug"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioValor.slug"
                            maxlength="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Color (hexadecimal)"
                        :error="formularioValor.errors.color_hex"
                        :requerido="atributoDelValor?.tipo === 'color'"
                        :opcional="atributoDelValor?.tipo !== 'color'"
                    >
                        <div class="flex items-center gap-2">
                            <Input
                                :id="id"
                                v-model="formularioValor.color_hex"
                                maxlength="7"
                                placeholder="#RRGGBB"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 max-w-32 font-mono md:text-compacto"
                            />
                            <span
                                v-if="
                                    /^#[0-9A-Fa-f]{6}$/.test(
                                        formularioValor.color_hex,
                                    )
                                "
                                class="size-6 rounded-sm border"
                                :style="{
                                    backgroundColor: formularioValor.color_hex,
                                }"
                                aria-hidden="true"
                            />
                        </div>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formularioValor.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioValor.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoValor = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-valor"
                        size="sm"
                        :disabled="formularioValor.processing"
                    >
                        <Spinner v-if="formularioValor.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            :titulo="tituloEliminacion"
            descripcion="Esta acción no se puede deshacer. Solo se eliminan elementos que ninguna variante usa."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
