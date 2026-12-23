<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import SelectorBusqueda from '@/components/comercial/SelectorBusqueda.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    buscarProductos,
    edit,
    update,
} from '@/routes/admin/posventa/politicas';
import {
    destroy as retirarProducto,
    store as guardarProducto,
} from '@/routes/admin/posventa/politicas/productos';
import type { OpcionSelector } from '@/types';
import type { ResultadoBusqueda } from '@/types/comercial';

const props = defineProps<{
    politica: {
        dias_ventana_devolucion: number | null;
        regla_personalizados: string | null;
        dias_garantia: number | null;
        dias_vigencia_cotizacion: number | null;
        politica_devoluciones: string | null;
        politica_garantias: string | null;
        condiciones_cotizacion: string | null;
        actualizada: string | null;
    };
    reglas: OpcionSelector[];
    productos: {
        id: number;
        producto: string;
        dias_vigencia: number;
        cobertura: string | null;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Políticas de posventa', href: edit() }] },
});

const texto = (valor: number | null): string =>
    valor === null ? '' : String(valor);

const formulario = useForm({
    dias_ventana_devolucion: texto(props.politica.dias_ventana_devolucion),
    regla_personalizados: props.politica.regla_personalizados ?? '',
    dias_garantia: texto(props.politica.dias_garantia),
    dias_vigencia_cotizacion: texto(props.politica.dias_vigencia_cotizacion),
    politica_devoluciones: props.politica.politica_devoluciones ?? '',
    politica_garantias: props.politica.politica_garantias ?? '',
    condiciones_cotizacion: props.politica.condiciones_cotizacion ?? '',
});

function guardar(): void {
    formulario.submit(update(), { preserveScroll: true });
}

const producto = ref<ResultadoBusqueda | null>(null);
const formularioProducto = useForm({
    producto_id: 0,
    dias_vigencia: '',
    cobertura: '',
});

function agregarProducto(): void {
    formularioProducto
        .transform((datos) => ({
            ...datos,
            producto_id: producto.value?.id ?? 0,
        }))
        .submit(guardarProducto(), {
            preserveScroll: true,
            onSuccess: () => {
                formularioProducto.reset();
                producto.value = null;
            },
        });
}

function retirar(id: number): void {
    router.visit(retirarProducto(id), { preserveScroll: true });
}

const pendientes = [
    props.politica.dias_ventana_devolucion === null
        ? 'ventana de devolución'
        : null,
    props.politica.regla_personalizados === null
        ? 'regla de personalizados'
        : null,
    props.politica.dias_garantia === null ? 'garantía general' : null,
    props.politica.dias_vigencia_cotizacion === null
        ? 'vigencia de cotizaciones'
        : null,
].filter((p): p is string => p !== null);
</script>

<template>
    <Head title="Políticas de posventa" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Políticas de posventa"
            :descripcion="
                politica.actualizada
                    ? `Última actualización: ${politica.actualizada}`
                    : 'Aún no se ha guardado ninguna política.'
            "
        />
        <div class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso
                v-if="pendientes.length > 0"
                tono="advertencia"
                titulo="Pendiente de configurar"
            >
                {{ pendientes.join(', ') }}. Mientras falte la ventana, el
                portal no acepta devoluciones; sin regla, no acepta productos
                personalizados; sin vigencia, no hay garantía general; sin
                vigencia de cotizaciones, cada cotización debe indicar su fecha.
            </Aviso>

            <form class="flex flex-col gap-6" @submit.prevent="guardar">
                <section :class="claseSeccion">
                    <h2 :class="claseTituloSeccion">Devoluciones</h2>
                    <div class="grid gap-4 p-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Ventana de devolución (días)"
                            :error="formulario.errors.dias_ventana_devolucion"
                            ayuda="Días naturales desde la entrega. Vacío = pendiente."
                        >
                            <Input
                                :id="id"
                                v-model="formulario.dias_ventana_devolucion"
                                inputmode="numeric"
                                :class="claseInput"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            etiqueta="Productos personalizados"
                            :error="formulario.errors.regla_personalizados"
                        >
                            <SelectorFiltro
                                v-model="formulario.regla_personalizados"
                                :opciones="reglas"
                                etiqueta="Regla para productos personalizados"
                                texto-todos="Pendiente de configurar"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            class="sm:col-span-2"
                            etiqueta="Política de devoluciones (texto para el cliente)"
                            :error="formulario.errors.politica_devoluciones"
                            opcional
                        >
                            <Textarea
                                :id="id"
                                v-model="formulario.politica_devoluciones"
                                rows="4"
                                maxlength="5000"
                                class="md:text-compacto"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>
                </section>

                <section :class="claseSeccion">
                    <h2 :class="claseTituloSeccion">Garantías</h2>
                    <div class="grid gap-4 p-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Garantía general (días)"
                            :error="formulario.errors.dias_garantia"
                            ayuda="Se aplica a productos sin vigencia propia. Vacío = sin garantía general."
                        >
                            <Input
                                :id="id"
                                v-model="formulario.dias_garantia"
                                inputmode="numeric"
                                :class="claseInput"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            class="sm:col-span-2"
                            etiqueta="Política de garantías (texto para el cliente)"
                            :error="formulario.errors.politica_garantias"
                            opcional
                        >
                            <Textarea
                                :id="id"
                                v-model="formulario.politica_garantias"
                                rows="4"
                                maxlength="5000"
                                class="md:text-compacto"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>
                </section>

                <section :class="claseSeccion">
                    <h2 :class="claseTituloSeccion">Cotizaciones</h2>
                    <div class="grid gap-4 p-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Vigencia predeterminada (días)"
                            :error="formulario.errors.dias_vigencia_cotizacion"
                        >
                            <Input
                                :id="id"
                                v-model="formulario.dias_vigencia_cotizacion"
                                inputmode="numeric"
                                :class="claseInput"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            class="sm:col-span-2"
                            etiqueta="Condiciones predeterminadas"
                            :error="formulario.errors.condiciones_cotizacion"
                            opcional
                        >
                            <Textarea
                                :id="id"
                                v-model="formulario.condiciones_cotizacion"
                                rows="4"
                                maxlength="5000"
                                class="md:text-compacto"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>
                </section>

                <div class="flex justify-end">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        Guardar políticas
                    </Button>
                </div>
            </form>

            <section :class="claseSeccion">
                <h2 :class="claseTituloSeccion">Garantía por producto</h2>
                <ul class="divide-y text-compacto">
                    <li
                        v-for="item in productos"
                        :key="item.id"
                        class="flex items-center justify-between gap-3 px-4 py-2"
                    >
                        <div>
                            <p>{{ item.producto }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.dias_vigencia }} días<template
                                    v-if="item.cobertura"
                                >
                                    · {{ item.cobertura }}</template
                                >
                            </p>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Quitar la vigencia propia de ${item.producto}`"
                            @click="retirar(item.id)"
                        >
                            <Trash2 />
                        </Button>
                    </li>
                    <li
                        v-if="productos.length === 0"
                        class="px-4 py-3 text-muted-foreground"
                    >
                        Todos los productos usan la garantía general.
                    </li>
                </ul>
                <form
                    class="grid items-end gap-3 border-t p-4 sm:grid-cols-[1fr_8rem_1fr_auto]"
                    @submit.prevent="agregarProducto"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Producto"
                        :error="formularioProducto.errors.producto_id"
                    >
                        <SelectorBusqueda
                            :id="id"
                            v-model="producto"
                            :ruta="buscarProductos"
                            :invalido="invalido"
                            :described-by="describedBy"
                            placeholder="Buscar producto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Días"
                        :error="formularioProducto.errors.dias_vigencia"
                    >
                        <Input
                            :id="id"
                            v-model="formularioProducto.dias_vigencia"
                            inputmode="numeric"
                            :class="claseInput"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Cobertura"
                        :error="formularioProducto.errors.cobertura"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioProducto.cobertura"
                            maxlength="500"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            producto === null || formularioProducto.processing
                        "
                    >
                        Guardar
                    </Button>
                </form>
            </section>
        </div>
    </div>
</template>
