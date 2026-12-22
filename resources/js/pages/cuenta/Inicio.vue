<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { edit as editarPerfil } from '@/routes/profile';
import { edit as editarSeguridad } from '@/routes/security';

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const primerNombre = computed(
    () => usuario.value?.name.trim().split(/\s+/)[0] ?? '',
);
const correoVerificado = computed(() =>
    Boolean(usuario.value?.email_verified_at),
);
const dosFactores = computed(() =>
    Boolean(usuario.value?.two_factor_confirmed_at),
);
</script>

<template>
    <Head title="Mi cuenta" />

    <div class="flex flex-col gap-8">
        <header class="space-y-1">
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                {{ primerNombre ? `Hola, ${primerNombre}` : 'Mi cuenta' }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Administra tus datos y la seguridad de tu cuenta.
            </p>
        </header>

        <section
            class="rounded-md border bg-surface"
            aria-labelledby="estado-cuenta"
        >
            <h2
                id="estado-cuenta"
                class="border-b px-4 py-2.5 text-sm font-medium"
            >
                Estado de la cuenta
            </h2>
            <dl class="divide-y text-sm">
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <dt class="text-muted-foreground">Correo electrónico</dt>
                    <dd class="flex flex-col items-end gap-0.5 text-right">
                        <span class="break-all">{{ usuario?.email }}</span>
                        <IndicadorEstado
                            :etiqueta="
                                correoVerificado
                                    ? 'Verificado'
                                    : 'Sin verificar'
                            "
                            :tono="correoVerificado ? 'exito' : 'advertencia'"
                        />
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <dt class="text-muted-foreground">
                        Verificación en dos pasos
                    </dt>
                    <dd>
                        <IndicadorEstado
                            :etiqueta="dosFactores ? 'Activa' : 'Desactivada'"
                            :tono="dosFactores ? 'exito' : 'neutro'"
                        />
                    </dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="accesos-cuenta">
            <h2 id="accesos-cuenta" class="sr-only">Accesos</h2>
            <ul class="divide-y rounded-md border bg-surface">
                <li>
                    <Link
                        :href="editarPerfil()"
                        class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">Perfil</span>
                            <span class="block text-muted-foreground"
                                >Nombre y correo electrónico</span
                            >
                        </span>
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
                <li>
                    <Link
                        :href="editarSeguridad()"
                        class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">Seguridad</span>
                            <span class="block text-muted-foreground"
                                >Contraseña, llaves de acceso y verificación en
                                dos pasos</span
                            >
                        </span>
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
