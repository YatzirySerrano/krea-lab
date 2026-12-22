<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Aviso from '@/components/admin/Aviso.vue';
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
    show,
    store,
    update,
} from '@/routes/admin/finanzas/cuentas';
import type { BreadcrumbItem, OpcionSelector } from '@/types';

type CuentaEdicion = {
    id: number;
    nombre: string;
    tipo: string;
    banco: string | null;
    ultimos_digitos: string | null;
    activa: boolean;
    saldo_inicial: string | null;
    fecha_saldo_inicial: string;
};

const props = defineProps<{
    cuenta: CuentaEdicion | null;
    tipos: OpcionSelector[];
    conMovimientos: boolean;
}>();

defineOptions({
    layout: (p: { cuenta: { id: number; nombre: string } | null }) => ({
        breadcrumbs: (p.cuenta
            ? [
                  { title: 'Cuentas', href: index() },
                  { title: p.cuenta.nombre, href: show(p.cuenta.id) },
                  { title: 'Editar', href: edit(p.cuenta.id) },
              ]
            : [
                  { title: 'Cuentas', href: index() },
                  { title: 'Nueva cuenta', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

const formulario = useForm({
    nombre: props.cuenta?.nombre ?? '',
    tipo: props.cuenta?.tipo ?? '',
    banco: props.cuenta?.banco ?? '',
    ultimos_digitos: props.cuenta?.ultimos_digitos ?? '',
    saldo_inicial: props.cuenta?.saldo_inicial ?? '0',
    fecha_saldo_inicial: props.cuenta?.fecha_saldo_inicial ?? '',
    activa: props.cuenta?.activa ?? true,
});

function guardar(): void {
    formulario.submit(props.cuenta ? update(props.cuenta.id) : store(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="cuenta ? `Editar ${cuenta.nombre}` : 'Nueva cuenta'" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="cuenta ? `Editar ${cuenta.nombre}` : 'Nueva cuenta'"
        />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="conMovimientos" tono="info">
                La cuenta ya tiene movimientos: el tipo, el saldo inicial y su
                fecha ya no se pueden cambiar.
            </Aviso>
            <section :class="claseSeccion" aria-labelledby="seccion-cuenta">
                <h2 id="seccion-cuenta" :class="claseTituloSeccion">Cuenta</h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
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
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.tipo"
                            :opciones="tipos"
                            etiqueta="Tipo"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Banco"
                        :error="formulario.errors.banco"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.banco"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Últimos 4 dígitos"
                        :error="formulario.errors.ultimos_digitos"
                        ayuda="Solo para identificarla; nunca el número completo."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.ultimos_digitos"
                            inputmode="numeric"
                            maxlength="4"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Saldo inicial (MXN)"
                        :error="
                            formulario.errors.saldo_inicial ??
                            (
                                formulario.errors as Record<
                                    string,
                                    string | undefined
                                >
                            ).saldo_inicial_centavos
                        "
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.saldo_inicial"
                            inputmode="decimal"
                            :disabled="conMovimientos"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha del saldo inicial"
                        :error="formulario.errors.fecha_saldo_inicial"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_saldo_inicial"
                            type="date"
                            :disabled="conMovimientos"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox v-model="formulario.activa" />
                        Cuenta activa
                    </label>
                </div>
            </section>
            <div class="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar
                </Button>
            </div>
        </form>
    </div>
</template>
