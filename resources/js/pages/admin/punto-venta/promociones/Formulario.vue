<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { claseInput } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { estado as estadoCupon } from '@/routes/admin/punto-venta/cupones';
import {
    create,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/punto-venta/promociones';
import { store as guardarCupon } from '@/routes/admin/punto-venta/promociones/cupones';
import type { OpcionSelector } from '@/types';

type PromocionEditable = {
    id: number;
    nombre: string;
    descripcion: string;
    tipo_descuento: string;
    porcentaje: string;
    monto: string;
    alcance: string;
    objetivos: number[];
    minimo_compra: string;
    inicia_en: string | null;
    termina_en: string;
    limite_usos_total: number | null;
    limite_usos_por_cliente: number | null;
    acumulable: boolean;
    prioridad: number;
    canal_tienda_en_linea: boolean;
    canal_punto_venta: boolean;
    requiere_cupon: boolean;
    activa: boolean;
};

type CuponFila = {
    id: number;
    codigo: string;
    limite_usos: number | null;
    limite_usos_por_cliente: number | null;
    usos: number;
    activo: boolean;
};

const props = defineProps<{
    promocion: PromocionEditable | null;
    cupones: CuponFila[];
    tipos: OpcionSelector[];
    alcances: OpcionSelector[];
    objetivosPorAlcance: Record<string, OpcionSelector[]>;
    zona: string;
}>();

defineOptions({
    layout: (p: { promocion: { id: number; nombre: string } | null }) => ({
        breadcrumbs: [
            { title: 'Promociones', href: index() },
            p.promocion
                ? { title: p.promocion.nombre, href: edit(p.promocion.id) }
                : { title: 'Nueva', href: create() },
        ],
    }),
});

const p = props.promocion;
const formulario = useForm({
    nombre: p?.nombre ?? '',
    descripcion: p?.descripcion ?? '',
    tipo_descuento: p?.tipo_descuento ?? 'porcentaje',
    porcentaje: p?.porcentaje ?? '',
    monto: p?.monto ?? '',
    alcance: p?.alcance ?? 'pedido',
    objetivos: [...(p?.objetivos ?? [])] as number[],
    minimo_compra: p?.minimo_compra ?? '',
    inicia_en: p?.inicia_en ?? '',
    termina_en: p?.termina_en ?? '',
    limite_usos_total:
        p?.limite_usos_total === null || p === null
            ? ''
            : String(p.limite_usos_total),
    limite_usos_por_cliente:
        p?.limite_usos_por_cliente === null || p === null
            ? ''
            : String(p.limite_usos_por_cliente),
    acumulable: p?.acumulable ?? false,
    prioridad: String(p?.prioridad ?? 0),
    canal_tienda_en_linea: p?.canal_tienda_en_linea ?? true,
    canal_punto_venta: p?.canal_punto_venta ?? true,
    requiere_cupon: p?.requiere_cupon ?? false,
    activa: p?.activa ?? true,
});

const filtroObjetivos = ref('');
const objetivosDisponibles = computed(() => {
    const texto = filtroObjetivos.value.trim().toLowerCase();
    const opciones = props.objetivosPorAlcance[formulario.alcance] ?? [];

    return texto === ''
        ? opciones
        : opciones.filter((o) => o.etiqueta.toLowerCase().includes(texto));
});

function alternarObjetivo(valor: string, marcado: boolean): void {
    const id = Number(valor);
    formulario.objetivos = marcado
        ? [...new Set([...formulario.objetivos, id])]
        : formulario.objetivos.filter((o) => o !== id);
}

function cambiarAlcance(valor: string): void {
    formulario.alcance = valor;
    formulario.objetivos = [];
}

function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            objetivos: datos.alcance === 'pedido' ? [] : datos.objetivos,
        }))
        .submit(props.promocion ? update(props.promocion.id) : store(), {
            preserveScroll: true,
        });
}

const cupon = useForm({
    codigo: '',
    limite_usos: '',
    limite_usos_por_cliente: '',
});

function crearCupon(): void {
    if (!props.promocion) {
        return;
    }

    cupon.submit(guardarCupon(props.promocion.id), {
        preserveScroll: true,
        onSuccess: () => cupon.reset(),
    });
}

const cambioCupon = useForm({ activo: true });

function alternarCupon(fila: CuponFila): void {
    cambioCupon.activo = !fila.activo;
    cambioCupon.submit(estadoCupon(fila.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="promocion ? promocion.nombre : 'Nueva promoción'" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="promocion ? promocion.nombre : 'Nueva promoción'"
            :descripcion="`Fechas en hora comercial (${zona}). El fin es exclusivo. Sin acumular, solo aplica la de mayor descuento.`"
        >
            <template #acciones>
                <Button
                    type="button"
                    size="sm"
                    :disabled="formulario.processing"
                    @click="guardar"
                    >Guardar</Button
                >
            </template>
        </PageHeader>

        <form
            class="grid gap-4 px-4 py-4 text-compacto md:px-6 lg:grid-cols-2"
            @submit.prevent="guardar"
        >
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Nombre"
                    :error="formulario.errors.nombre"
                    requerido
                    class="sm:col-span-2"
                >
                    <Input
                        :id="id"
                        v-model="formulario.nombre"
                        maxlength="120"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Descripción interna"
                    :error="formulario.errors.descripcion"
                    opcional
                    class="sm:col-span-2"
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.descripcion"
                        rows="2"
                        maxlength="500"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Tipo de descuento"
                    :error="formulario.errors.tipo_descuento"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.tipo_descuento"
                        :opciones="tipos"
                        etiqueta="Tipo de descuento"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-if="formulario.tipo_descuento === 'porcentaje'"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Porcentaje (%)"
                    :error="formulario.errors.porcentaje"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.porcentaje"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-else
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Monto (MXN)"
                    :error="formulario.errors.monto"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.monto"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Compra mínima (MXN)"
                    :error="formulario.errors.minimo_compra"
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formulario.minimo_compra"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Prioridad"
                    :error="formulario.errors.prioridad"
                    ayuda="Mayor primero al acumular."
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formulario.prioridad"
                        inputmode="numeric"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Inicia"
                    :error="formulario.errors.inicia_en"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.inicia_en"
                        type="datetime-local"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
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
                        :class="claseInput"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Límite de usos total"
                    :error="formulario.errors.limite_usos_total"
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formulario.limite_usos_total"
                        inputmode="numeric"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Límite por cliente"
                    :error="formulario.errors.limite_usos_por_cliente"
                    ayuda="Exige identificar al cliente."
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formulario.limite_usos_por_cliente"
                        inputmode="numeric"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <div class="grid gap-2 sm:col-span-2 sm:grid-cols-2">
                    <label class="flex items-center gap-2"
                        ><Switch v-model="formulario.canal_punto_venta" />Punto
                        de venta</label
                    >
                    <label class="flex items-center gap-2"
                        ><Switch
                            v-model="formulario.canal_tienda_en_linea"
                        />Tienda en línea</label
                    >
                    <label class="flex items-center gap-2"
                        ><Switch v-model="formulario.acumulable" />Acumulable
                        con otras</label
                    >
                    <label class="flex items-center gap-2"
                        ><Switch v-model="formulario.requiere_cupon" />Requiere
                        cupón</label
                    >
                    <label class="flex items-center gap-2"
                        ><Switch v-model="formulario.activa" />Activa</label
                    >
                </div>
                <p
                    v-if="formulario.errors.canal_punto_venta"
                    class="text-xs text-danger-foreground sm:col-span-2"
                >
                    {{ formulario.errors.canal_punto_venta }}
                </p>
            </fieldset>

            <div class="space-y-4">
                <fieldset class="space-y-2">
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Aplica a"
                        :error="
                            formulario.errors.alcance ||
                            formulario.errors.objetivos
                        "
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            :model-value="formulario.alcance"
                            :opciones="alcances"
                            etiqueta="Aplica a"
                            texto-todos="Selecciona…"
                            @update:model-value="cambiarAlcance"
                        />
                    </CampoFormulario>
                    <template v-if="formulario.alcance !== 'pedido'">
                        <Input
                            v-model="filtroObjetivos"
                            placeholder="Filtrar"
                            aria-label="Filtrar opciones"
                            :class="claseInput"
                        />
                        <ul
                            class="max-h-64 overflow-auto rounded-md border p-2"
                        >
                            <li
                                v-for="o in objetivosDisponibles"
                                :key="o.valor"
                            >
                                <label class="flex items-center gap-2 py-0.5">
                                    <input
                                        type="checkbox"
                                        class="size-3.5 accent-primary"
                                        :checked="
                                            formulario.objetivos.includes(
                                                Number(o.valor),
                                            )
                                        "
                                        @change="
                                            alternarObjetivo(
                                                o.valor,
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    {{ o.etiqueta }}
                                </label>
                            </li>
                            <li
                                v-if="objetivosDisponibles.length === 0"
                                class="text-muted-foreground"
                            >
                                Sin opciones.
                            </li>
                        </ul>
                        <p class="text-xs text-muted-foreground">
                            {{ formulario.objetivos.length }} seleccionado(s).
                        </p>
                    </template>
                </fieldset>

                <section
                    v-if="promocion"
                    class="space-y-2 rounded-md border p-3"
                >
                    <h2 class="text-xs font-medium text-muted-foreground">
                        Cupones
                    </h2>
                    <p
                        v-if="!promocion.requiere_cupon"
                        class="text-xs text-muted-foreground"
                    >
                        Activa «Requiere cupón» y guarda para crear códigos.
                    </p>
                    <template v-else>
                        <div
                            class="grid gap-2 sm:grid-cols-[1fr_6rem_6rem_auto] sm:items-end"
                        >
                            <CampoFormulario
                                v-slot="{ id }"
                                etiqueta="Código"
                                :error="cupon.errors.codigo"
                                requerido
                            >
                                <Input
                                    :id="id"
                                    v-model="cupon.codigo"
                                    maxlength="40"
                                    :class="[claseInput, 'font-mono uppercase']"
                                />
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id }"
                                etiqueta="Usos"
                                :error="cupon.errors.limite_usos"
                                opcional
                            >
                                <Input
                                    :id="id"
                                    v-model="cupon.limite_usos"
                                    inputmode="numeric"
                                    :class="[claseInput, 'text-right']"
                                />
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id }"
                                etiqueta="Por cliente"
                                :error="cupon.errors.limite_usos_por_cliente"
                                opcional
                            >
                                <Input
                                    :id="id"
                                    v-model="cupon.limite_usos_por_cliente"
                                    inputmode="numeric"
                                    :class="[claseInput, 'text-right']"
                                />
                            </CampoFormulario>
                            <Button
                                type="button"
                                size="sm"
                                :disabled="cupon.processing"
                                @click="crearCupon"
                                ><Plus />Agregar</Button
                            >
                        </div>
                        <table v-if="cupones.length > 0" class="w-full">
                            <thead class="text-xs text-muted-foreground">
                                <tr>
                                    <th class="py-1 text-left font-normal">
                                        Código
                                    </th>
                                    <th class="py-1 text-right font-normal">
                                        Usos
                                    </th>
                                    <th class="py-1 text-right font-normal">
                                        Por cliente
                                    </th>
                                    <th class="py-1 text-left font-normal">
                                        Estado
                                    </th>
                                    <th class="py-1">
                                        <span class="sr-only">Acciones</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="c in cupones"
                                    :key="c.id"
                                    class="border-t"
                                >
                                    <td class="py-1 font-mono">
                                        {{ c.codigo }}
                                    </td>
                                    <td class="py-1 text-right tabular-nums">
                                        {{ c.usos
                                        }}<template v-if="c.limite_usos">
                                            / {{ c.limite_usos }}</template
                                        >
                                    </td>
                                    <td class="py-1 text-right tabular-nums">
                                        {{ c.limite_usos_por_cliente ?? '—' }}
                                    </td>
                                    <td class="py-1">
                                        <IndicadorEstado
                                            :etiqueta="
                                                c.activo ? 'Activo' : 'Inactivo'
                                            "
                                            :tono="
                                                c.activo ? 'exito' : 'neutro'
                                            "
                                        />
                                    </td>
                                    <td class="py-1 text-right">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7"
                                            :disabled="cambioCupon.processing"
                                            @click="alternarCupon(c)"
                                        >
                                            {{
                                                c.activo
                                                    ? 'Desactivar'
                                                    : 'Activar'
                                            }}
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </template>
                </section>
            </div>
        </form>
    </div>
</template>
