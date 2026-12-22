<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { PATRON_PESOS } from '@/components/catalogo/importes';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Input } from '@/components/ui/input';
import type { OpcionSelector } from '@/types';
import type { RouteDefinition } from '@/wayfinder';
import { claseInput } from './estados';

/**
 * Registro de un cobro o pago contra un pedido o documento. Cada apertura genera una clave de idempotencia
 * nueva; reintentar el mismo envío no duplica el pago.
 */
const props = withDefaults(
    defineProps<{
        ruta: RouteDefinition<'post'>;
        titulo: string;
        descripcion?: string;
        cuentas: OpcionSelector[];
        metodos: OpcionSelector[];
        montoSugerido?: string;
        hoy: string;
    }>(),
    { descripcion: undefined, montoSugerido: '' },
);

const abierto = defineModel<boolean>('open', { default: false });

const formulario = useForm({
    cuenta_financiera_id: '',
    metodo: '',
    monto: '',
    fecha: '',
    referencia: '',
    notas: '',
    clave_idempotencia: '',
});

watch(abierto, (valor) => {
    if (valor) {
        formulario.reset();
        formulario.clearErrors();
        formulario.monto = props.montoSugerido;
        formulario.fecha = props.hoy;
        formulario.cuenta_financiera_id = props.cuentas[0]?.valor ?? '';
        formulario.clave_idempotencia = nuevaClaveIdempotencia();
    }
});

function confirmar(): void {
    formulario.submit(props.ruta, {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
        },
    });
}

const camposVisibles = [
    'cuenta_financiera_id',
    'metodo',
    'monto',
    'fecha',
    'referencia',
];

function errorGeneral(): string | undefined {
    const errores = formulario.errors as Record<string, string | undefined>;

    return Object.entries(errores).find(
        ([clave, valor]) => !camposVisibles.includes(clave) && valor,
    )?.[1];
}
</script>

<template>
    <DialogoConfirmacion
        v-model:open="abierto"
        :titulo="titulo"
        :descripcion="descripcion"
        texto-confirmar="Registrar"
        :procesando="formulario.processing"
        @confirmar="confirmar"
    >
        <div class="grid gap-3 sm:grid-cols-2">
            <CampoFormulario
                v-slot="{ id }"
                etiqueta="Cuenta"
                :error="formulario.errors.cuenta_financiera_id"
                requerido
            >
                <SelectorFiltro
                    :id="id"
                    v-model="formulario.cuenta_financiera_id"
                    :opciones="cuentas"
                    etiqueta="Cuenta"
                    texto-todos="Selecciona…"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id }"
                etiqueta="Método"
                :error="formulario.errors.metodo"
                requerido
            >
                <SelectorFiltro
                    :id="id"
                    v-model="formulario.metodo"
                    :opciones="metodos"
                    etiqueta="Método"
                    texto-todos="Selecciona…"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Monto (MXN)"
                :error="formulario.errors.monto"
                requerido
            >
                <Input
                    :id="id"
                    v-model="formulario.monto"
                    inputmode="decimal"
                    :pattern="PATRON_PESOS"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    :class="[claseInput, 'text-right tabular-nums']"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Fecha"
                :error="formulario.errors.fecha"
                requerido
            >
                <Input
                    :id="id"
                    v-model="formulario.fecha"
                    type="date"
                    :max="hoy"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    :class="claseInput"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Referencia"
                :error="formulario.errors.referencia"
                opcional
                class="sm:col-span-2"
            >
                <Input
                    :id="id"
                    v-model="formulario.referencia"
                    maxlength="120"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    :class="claseInput"
                />
            </CampoFormulario>
        </div>
        <p v-if="errorGeneral()" class="text-xs text-danger-foreground">
            {{ errorGeneral() }}
        </p>
    </DialogoConfirmacion>
</template>
