<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Megaphone, Plus } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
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
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/contenido/banners';
import type { ColumnaTabla } from '@/types';
import type { BannerFila } from '@/types/contenidoAdmin';

defineProps<{
    banners: BannerFila[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Anuncios', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'texto', titulo: 'Anuncio' },
    { clave: 'vigencia', titulo: 'Vigencia', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const dialogoAbierto = ref(false);
const editado = ref<BannerFila | null>(null);
const formulario = useForm({
    texto: '',
    enlace_texto: '',
    enlace_url: '',
    inicia_en: '',
    termina_en: '',
    visible: true,
    orden: 0,
});

function abrir(banner: BannerFila | null): void {
    editado.value = banner;
    formulario.clearErrors();
    formulario.texto = banner?.texto ?? '';
    formulario.enlace_texto = banner?.enlace_texto ?? '';
    formulario.enlace_url = banner?.enlace_url ?? '';
    formulario.inicia_en = banner?.inicia_en ?? '';
    formulario.termina_en = banner?.termina_en ?? '';
    formulario.visible = banner?.visible ?? true;
    formulario.orden = banner?.orden ?? 0;
    dialogoAbierto.value = true;
}

function guardar(): void {
    const banner = editado.value;
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    };

    if (banner) {
        formulario.put(update.url(banner.id), opciones);
    } else {
        formulario.post(store.url(), opciones);
    }
}

function fecha(valor: string | null): string {
    return valor === null ? '' : valor.replace('T', ' ');
}

const porEliminar = ref<BannerFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(banner: BannerFila): void {
    porEliminar.value = banner;
    confirmacionAbierta.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(destroy(porEliminar.value.id), {
        preserveScroll: true,
        onStart: () => (eliminando.value = true),
        onFinish: () => {
            eliminando.value = false;
            confirmacionAbierta.value = false;
        },
    });
}
</script>

<template>
    <Head title="Anuncios" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Anuncios"
            descripcion="Avisos breves en la parte superior de la tienda, con vigencia opcional."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrir(null)">
                    <Plus />
                    Nuevo anuncio
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="banners"
                etiqueta="Anuncios de la tienda"
            >
                <template #celda-texto="{ fila }">
                    <span class="font-medium text-foreground">{{
                        fila.texto
                    }}</span>
                    <span
                        v-if="fila.enlace_url"
                        class="block font-mono text-xs text-muted-foreground"
                        >{{ fila.enlace_texto }} → {{ fila.enlace_url }}</span
                    >
                </template>
                <template #celda-vigencia="{ fila }">
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{
                            fila.inicia_en || fila.termina_en
                                ? `${fecha(fila.inicia_en) || 'Sin inicio'} – ${fecha(fila.termina_en) || 'Sin término'}`
                                : 'Permanente'
                        }}
                    </span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="
                            fila.vigente
                                ? 'En la tienda'
                                : fila.visible
                                  ? 'Fuera de vigencia'
                                  : 'Oculto'
                        "
                        :tono="fila.vigente ? 'exito' : 'neutro'"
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
                            @click="pedirEliminacion(fila)"
                        >
                            Eliminar
                        </Button>
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Megaphone"
                        titulo="Aún no hay anuncios"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{ editado ? 'Editar anuncio' : 'Nuevo anuncio' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Las fechas están en hora de la Ciudad de México.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-banner"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Texto"
                        :error="formulario.errors.texto"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.texto"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Texto del enlace"
                        :error="formulario.errors.enlace_texto"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.enlace_texto"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Destino del enlace"
                        :error="formulario.errors.enlace_url"
                        ayuda="Ruta interna (/catalogo), un enlace https, mailto: o tel:"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.enlace_url"
                            maxlength="255"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Inicia"
                        :error="formulario.errors.inicia_en"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.inicia_en"
                            type="datetime-local"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Termina"
                        :error="formulario.errors.termina_en"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.termina_en"
                            type="datetime-local"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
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
                    <label
                        class="flex items-center gap-2 self-end pb-1.5 text-compacto"
                    >
                        <Checkbox v-model="formulario.visible" />
                        Visible
                    </label>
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
                        form="formulario-banner"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            titulo="¿Eliminar el anuncio?"
            :descripcion="porEliminar?.texto"
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
