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
import { edit, update } from '@/routes/admin/tienda/pasarela';
import type { OpcionSelector } from '@/types';

/**
 * Configuración de Openpay (solo sandbox). Las llaves secretas nunca llegan al navegador: el campo vacío conserva
 * la guardada. Guardar exige el permiso sensible, 2FA y confirmar la contraseña.
 */
const props = defineProps<{
    configuracion: {
        merchant_id: string | null;
        llave_publica: string | null;
        tiene_llave_privada: boolean;
        webhook_usuario: string | null;
        tiene_webhook_password: boolean;
        cuenta_financiera_id: number | null;
        metodo_tarjeta: boolean;
        metodo_tienda: boolean;
        metodo_spei: boolean;
        usar_3ds: boolean;
        minutos_reserva: number | null;
        horas_vigencia_referencia: number | null;
        codigo_verificacion_webhook: string | null;
        verificacion_recibida_en: string | null;
        actualizado_en: string | null;
    };
    estado: {
        pasarelaActiva: 'simulador' | 'openpay';
        modo: string;
        credencialesCompletas: boolean;
        webhookUrl: string;
        minutosReservaPredeterminados: number;
        horasReferenciaPredeterminadas: number;
    };
    cuentas: OpcionSelector[];
    puedeConfigurar: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Pasarela de pagos', href: edit() }] },
});

const c = props.configuracion;
const form = useForm({
    merchant_id: c.merchant_id ?? '',
    llave_publica: c.llave_publica ?? '',
    llave_privada: '',
    webhook_usuario: c.webhook_usuario ?? '',
    webhook_password: '',
    cuenta_financiera_id: c.cuenta_financiera_id?.toString() ?? '',
    metodo_tarjeta: c.metodo_tarjeta,
    metodo_tienda: c.metodo_tienda,
    metodo_spei: c.metodo_spei,
    usar_3ds: c.usar_3ds,
    minutos_reserva: c.minutos_reserva?.toString() ?? '',
    horas_vigencia_referencia: c.horas_vigencia_referencia?.toString() ?? '',
});

function guardar(): void {
    form.submit(update(), {
        preserveScroll: true,
        onSuccess: () => form.reset('llave_privada', 'webhook_password'),
    });
}

const metodos = [
    { clave: 'metodo_tarjeta', etiqueta: 'Tarjeta (Openpay.js)' },
    { clave: 'metodo_tienda', etiqueta: 'Pago en tiendas (Paynet)' },
    { clave: 'metodo_spei', etiqueta: 'Transferencia SPEI' },
    {
        clave: 'usar_3ds',
        etiqueta: 'Exigir 3D Secure en todos los cargos con tarjeta',
    },
] as const;
</script>

<template>
    <Head title="Pasarela de pagos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Pasarela de pagos"
            descripcion="Openpay México en modo sandbox. Ningún cargo real: el modo producción no está habilitado."
        />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso
                v-if="estado.pasarelaActiva === 'simulador'"
                tono="advertencia"
            >
                Pasarela activa: simulador local (modo simulado). Los pagos de
                la tienda no llaman a Openpay.
            </Aviso>
            <Aviso v-else-if="!estado.credencialesCompletas" tono="advertencia">
                Faltan credenciales de Openpay: los pagos en línea no estarán
                disponibles.
            </Aviso>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-credenciales"
            >
                <h2 id="seccion-credenciales" :class="claseTituloSeccion">
                    Credenciales (sandbox)
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="ID de comercio"
                        :error="form.errors.merchant_id"
                    >
                        <Input
                            :id="id"
                            v-model="form.merchant_id"
                            autocomplete="off"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Llave pública"
                        :error="form.errors.llave_publica"
                    >
                        <Input
                            :id="id"
                            v-model="form.llave_publica"
                            autocomplete="off"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Llave privada"
                        :error="form.errors.llave_privada"
                        :ayuda="
                            c.tiene_llave_privada
                                ? 'Guardada (cifrada). Escribe una nueva solo para reemplazarla.'
                                : 'Sin capturar.'
                        "
                    >
                        <Input
                            :id="id"
                            v-model="form.llave_privada"
                            type="password"
                            autocomplete="new-password"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Cuenta financiera que recibe los cobros"
                        :error="form.errors.cuenta_financiera_id"
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.cuenta_financiera_id"
                            :opciones="cuentas"
                            etiqueta="Cuenta financiera"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-webhook">
                <h2 id="seccion-webhook" :class="claseTituloSeccion">
                    Webhook
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <p class="text-compacto sm:col-span-2">
                        URL para registrar en el panel de Openpay:
                        <code class="font-mono break-all select-all">{{
                            estado.webhookUrl
                        }}</code>
                    </p>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Usuario (HTTP Basic)"
                        :error="form.errors.webhook_usuario"
                    >
                        <Input
                            :id="id"
                            v-model="form.webhook_usuario"
                            autocomplete="off"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Contraseña (HTTP Basic)"
                        :error="form.errors.webhook_password"
                        :ayuda="
                            c.tiene_webhook_password
                                ? 'Guardada (cifrada). Mínimo 16 caracteres para reemplazarla.'
                                : 'Mínimo 16 caracteres.'
                        "
                    >
                        <Input
                            :id="id"
                            v-model="form.webhook_password"
                            type="password"
                            autocomplete="new-password"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <p
                        v-if="c.codigo_verificacion_webhook"
                        class="text-compacto sm:col-span-2"
                    >
                        Código de verificación recibido ({{
                            c.verificacion_recibida_en
                        }}):
                        <code class="font-mono select-all">{{
                            c.codigo_verificacion_webhook
                        }}</code>
                    </p>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-metodos">
                <h2 id="seccion-metodos" :class="claseTituloSeccion">
                    Métodos y vigencias
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <label
                        v-for="metodo in metodos"
                        :key="metodo.clave"
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox
                            v-model="form[metodo.clave]"
                            :disabled="!puedeConfigurar"
                        />
                        {{ metodo.etiqueta }}
                    </label>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Minutos de reserva (tarjeta)"
                        :error="form.errors.minutos_reserva"
                        :ayuda="`Vacío = ${estado.minutosReservaPredeterminados} min.`"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="form.minutos_reserva"
                            inputmode="numeric"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Horas de vigencia de referencias"
                        :error="form.errors.horas_vigencia_referencia"
                        :ayuda="`Vacío = ${estado.horasReferenciaPredeterminadas} h. También es la reserva de inventario.`"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="form.horas_vigencia_referencia"
                            inputmode="numeric"
                            :disabled="!puedeConfigurar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <div
                v-if="puedeConfigurar"
                class="flex items-center justify-end gap-3"
            >
                <span
                    v-if="c.actualizado_en"
                    class="text-compacto text-muted-foreground"
                    >Actualizado {{ c.actualizado_en }}</span
                >
                <Button type="submit" size="sm" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    Guardar
                </Button>
            </div>
        </form>
    </div>
</template>
