<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    claseEncabezadoSeccion,
    claseInput,
    claseSeccion,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { show as costeoReceta } from '@/routes/admin/produccion/costeo';
import { index, show, update } from '@/routes/admin/produccion/recetas';
import {
    activar,
    retirar,
    show as editorVersion,
    store as crearVersion,
} from '@/routes/admin/produccion/versiones';
import type { BreadcrumbItem, ColumnaTabla, TonoSemantico } from '@/types';
import type {
    EstadoVersionReceta,
    RecetaDatos,
    VersionRecetaFila,
} from '@/types/produccion';

const props = defineProps<{
    receta: RecetaDatos;
    versiones: VersionRecetaFila[];
    permisos: { editar: boolean; activar: boolean; verCosteo: boolean };
}>();

defineOptions({
    layout: (paginaProps: { receta: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Recetas', href: index() },
            {
                title: paginaProps.receta.nombre,
                href: show(paginaProps.receta.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const tonosVersion: Record<EstadoVersionReceta, TonoSemantico> = {
    borrador: 'info',
    activa: 'exito',
    retirada: 'neutro',
};

const formulario = useForm({
    nombre: props.receta.nombre,
    activo: props.receta.activo,
});

function guardarDatos(): void {
    formulario.submit(update(props.receta.id), { preserveScroll: true });
}

const hayBorrador = computed(() =>
    props.versiones.some((version) => version.estado === 'borrador'),
);

const versionActiva = computed(
    () =>
        props.versiones.find((version) => version.estado === 'activa') ?? null,
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'numero', titulo: 'Versión' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'vigencia', titulo: 'Vigencia', ocultarEnMovil: true },
    {
        clave: 'componentes',
        titulo: 'Componentes',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'operaciones',
        titulo: 'Operaciones',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: 'Acciones', alineacion: 'derecha' },
]);

const procesando = ref(false);

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.base ?? errores.version;
});

function nuevaVersion(baseVersionId: number | null): void {
    router.visit(crearVersion(props.receta.id), {
        data: baseVersionId !== null ? { base_version_id: baseVersionId } : {},
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => (procesando.value = false),
    });
}

type AccionVersion = {
    tipo: 'activar' | 'retirar';
    version: VersionRecetaFila;
};

const accionPendiente = ref<AccionVersion | null>(null);
const dialogoAbierto = computed({
    get: () => accionPendiente.value !== null,
    set: (abierto: boolean) => {
        if (!abierto) {
            accionPendiente.value = null;
        }
    },
});

const textoDialogo = computed(() => {
    const accion = accionPendiente.value;

    if (!accion) {
        return { titulo: '', descripcion: '', confirmar: '' };
    }

    if (accion.tipo === 'activar') {
        return {
            titulo: `Activar la versión ${accion.version.numero}`,
            descripcion: versionActiva.value
                ? `La versión ${versionActiva.value.numero} quedará retirada. La versión activada ya no podrá editarse.`
                : 'La versión activada ya no podrá editarse; los cambios posteriores requerirán una versión nueva.',
            confirmar: 'Activar versión',
        };
    }

    return {
        titulo: `Retirar la versión ${accion.version.numero}`,
        descripcion:
            'La receta quedará sin versión activa hasta que actives otra. La versión retirada se conserva como historial.',
        confirmar: 'Retirar versión',
    };
});

function confirmarAccion(): void {
    const accion = accionPendiente.value;

    if (!accion) {
        return;
    }

    const ruta =
        accion.tipo === 'activar'
            ? activar(accion.version.id)
            : retirar(accion.version.id);

    router.visit(ruta, {
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => {
            procesando.value = false;
            accionPendiente.value = null;
        },
    });
}
</script>

<template>
    <Head :title="receta.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="receta.nombre"
            :descripcion="`${receta.producto} · ${receta.variante ?? 'Todas las variantes'}`"
        >
            <template #acciones>
                <Button
                    v-if="permisos.verCosteo && versiones.length > 0"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="costeoReceta(receta.id)">Ver costo</Link>
                </Button>
                <Button
                    v-if="permisos.editar && !hayBorrador"
                    size="sm"
                    :disabled="procesando"
                    data-test="nueva-version"
                    @click="nuevaVersion(versionActiva?.id ?? null)"
                >
                    <Plus />
                    Nueva versión
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">
                {{ errorAccion }}
            </Aviso>

            <Aviso
                v-if="!versionActiva"
                tono="advertencia"
                titulo="Sin versión activa"
            >
                Esta receta no se usa para costeo ni producción hasta que
                actives una versión.
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-versiones">
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-versiones"
                        class="text-compacto font-medium"
                    >
                        Versiones
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Solo los borradores se editan. Una versión usada en
                        producción o costeo queda congelada.
                    </p>
                </div>
                <DataTable
                    :columnas="columnas"
                    :filas="versiones"
                    etiqueta="Versiones de la receta"
                    titulo-vacio="Aún no hay versiones"
                >
                    <template #celda-numero="{ fila }">
                        <Link
                            :href="editorVersion(fila.id)"
                            class="font-medium text-foreground tabular-nums hover:underline"
                            >Versión {{ fila.numero }}</Link
                        >
                        <span
                            v-if="fila.notas"
                            class="block max-w-xs truncate text-xs text-muted-foreground"
                            >{{ fila.notas }}</span
                        >
                    </template>
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonosVersion[fila.estado]"
                        />
                    </template>
                    <template #celda-vigencia="{ fila }">
                        <span v-if="fila.vigente_desde" class="block"
                            >Desde {{ fila.vigente_desde }}</span
                        >
                        <span
                            v-if="fila.retirada_en"
                            class="block text-xs text-muted-foreground"
                            >Retirada {{ fila.retirada_en }}</span
                        >
                        <span
                            v-if="!fila.vigente_desde && !fila.retirada_en"
                            class="text-muted-foreground"
                            >—</span
                        >
                    </template>
                    <template #celda-componentes="{ fila }">
                        <span class="tabular-nums">{{ fila.componentes }}</span>
                    </template>
                    <template #celda-operaciones="{ fila }">
                        <span class="tabular-nums">{{ fila.operaciones }}</span>
                    </template>
                    <template #celda-acciones="{ fila }">
                        <div class="flex flex-wrap justify-end gap-1.5">
                            <Button
                                v-if="
                                    permisos.activar &&
                                    fila.estado === 'borrador' &&
                                    fila.componentes + fila.operaciones > 0
                                "
                                size="sm"
                                variant="outline"
                                :disabled="procesando"
                                @click="
                                    accionPendiente = {
                                        tipo: 'activar',
                                        version: fila,
                                    }
                                "
                            >
                                Activar
                            </Button>
                            <Button
                                v-if="
                                    permisos.activar && fila.estado === 'activa'
                                "
                                size="sm"
                                variant="outline"
                                :disabled="procesando"
                                @click="
                                    accionPendiente = {
                                        tipo: 'retirar',
                                        version: fila,
                                    }
                                "
                            >
                                Retirar
                            </Button>
                            <Button
                                v-if="permisos.editar && !hayBorrador"
                                size="sm"
                                variant="ghost"
                                :disabled="procesando"
                                :aria-label="`Crear versión a partir de la versión ${fila.numero}`"
                                @click="nuevaVersion(fila.id)"
                            >
                                <Copy />
                                Copiar
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>

            <form
                v-if="permisos.editar"
                :class="[claseSeccion, 'max-w-3xl']"
                aria-labelledby="seccion-datos"
                novalidate
                @submit.prevent="guardarDatos"
            >
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos de la receta
                </h2>
                <div class="flex flex-col gap-4 p-4">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        requerido
                        :error="formulario.errors.nombre"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            :class="claseInput"
                            maxlength="150"
                            :aria-invalid="invalido"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                    <div class="flex items-center gap-2">
                        <Switch
                            id="receta-activa"
                            v-model="formulario.activo"
                        />
                        <label for="receta-activa" class="text-compacto"
                            >Receta activa</label
                        >
                    </div>
                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                formulario.processing || !formulario.isDirty
                            "
                        >
                            <Spinner v-if="formulario.processing" />
                            Guardar
                        </Button>
                    </div>
                </div>
            </form>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoAbierto"
            :titulo="textoDialogo.titulo"
            :descripcion="textoDialogo.descripcion"
            :texto-confirmar="textoDialogo.confirmar"
            :tono="accionPendiente?.tipo === 'retirar' ? 'peligro' : 'neutro'"
            :procesando="procesando"
            @confirmar="confirmarAccion"
        />
    </div>
</template>
