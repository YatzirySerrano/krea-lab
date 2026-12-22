<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Aviso from '@/components/admin/Aviso.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { index, preferencias } from '@/routes/admin/notificaciones';
import { guardar } from '@/routes/admin/notificaciones/preferencias';

type CanalPreferencia = { canal: string; activo: boolean };

type TipoPreferencia = {
    tipo: string;
    etiqueta: string;
    descripcion: string;
    canales: CanalPreferencia[];
};

const props = defineProps<{
    tipos: TipoPreferencia[];
    canales: Record<string, string>;
    correoVerificado: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Notificaciones', href: index() },
            { title: 'Preferencias', href: preferencias() },
        ],
    },
});

const formulario = useForm({
    preferencias: props.tipos.flatMap((tipo) =>
        tipo.canales.map((canal) => ({
            tipo: tipo.tipo,
            canal: canal.canal,
            activo: canal.activo,
        })),
    ),
});

function preferencia(tipo: string, canal: string) {
    return formulario.preferencias.find(
        (p) => p.tipo === tipo && p.canal === canal,
    );
}

function cambiar(tipo: string, canal: string, activo: boolean): void {
    const actual = preferencia(tipo, canal);

    if (actual) {
        actual.activo = activo;
    }
}

function guardarPreferencias(): void {
    formulario.submit(guardar(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Preferencias de notificación" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Preferencias de notificación"
            descripcion="Elige por qué canal recibes cada aviso. Solo recibes avisos de los módulos a los que tienes acceso."
        />

        <form
            class="flex max-w-3xl flex-col gap-4 px-4 py-4 md:px-6"
            @submit.prevent="guardarPreferencias"
        >
            <Aviso v-if="!correoVerificado" tono="advertencia">
                Verifica tu correo electrónico para recibir avisos por correo.
            </Aviso>

            <ul
                class="divide-y divide-border border-y border-border bg-surface"
            >
                <li
                    v-for="tipo in tipos"
                    :key="tipo.tipo"
                    class="flex flex-col gap-3 px-4 py-3 md:flex-row md:items-center md:justify-between"
                >
                    <div class="min-w-0">
                        <p class="text-compacto font-medium">
                            {{ tipo.etiqueta }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ tipo.descripcion }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <label
                            v-for="canal in tipo.canales"
                            :key="canal.canal"
                            class="flex items-center gap-2 text-compacto"
                        >
                            <Switch
                                :model-value="
                                    preferencia(tipo.tipo, canal.canal)
                                        ?.activo ?? false
                                "
                                @update:model-value="
                                    (valor: boolean) =>
                                        cambiar(tipo.tipo, canal.canal, valor)
                                "
                            />
                            {{ canales[canal.canal] ?? canal.canal }}
                        </label>
                    </div>
                </li>
            </ul>

            <div>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing || !formulario.isDirty"
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar preferencias
                </Button>
            </div>
        </form>
    </div>
</template>
