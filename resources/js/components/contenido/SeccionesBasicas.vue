<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import TarjetaProducto from '@/components/tienda/TarjetaProducto.vue';
import type { Enlace, SeccionContenido } from '@/types/contenido';

/**
 * Presentación simple y funcional de las secciones del CMS, sin efectos.
 * El agente líder la sustituirá por `RenderizadorSecciones` (componentes editoriales animados),
 * que consume el mismo contrato `SeccionContenido[]`.
 */
defineProps<{ secciones: SeccionContenido[] }>();

const superficies: Record<SeccionContenido['superficie'], string> = {
    marino: 'bg-foreground text-background',
    crema: 'bg-muted text-foreground',
    blanco: 'bg-background text-foreground',
    agua: 'bg-accent text-foreground',
};

function esInterno(enlace: Enlace | null): boolean {
    return (
        enlace !== null &&
        enlace.url.startsWith('/') &&
        !enlace.url.startsWith('//')
    );
}
</script>

<template>
    <div class="flex flex-col">
        <section
            v-for="seccion in secciones"
            :id="seccion.ancla ?? undefined"
            :key="seccion.id"
            :class="superficies[seccion.superficie]"
            :data-tipo="seccion.tipo"
            :data-variante="seccion.variante"
        >
            <div class="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
                <template v-if="seccion.tipo === 'hero'">
                    <div class="grid items-center gap-10 lg:grid-cols-2">
                        <div class="flex flex-col gap-5">
                            <p
                                v-if="seccion.datos.eslogan"
                                class="text-xs font-medium tracking-[0.18em] uppercase opacity-80"
                            >
                                {{ seccion.datos.eslogan }}
                            </p>
                            <h1
                                class="text-4xl leading-[1.05] font-semibold tracking-tight sm:text-6xl"
                            >
                                {{ seccion.datos.titular }}
                            </h1>
                            <p
                                v-if="seccion.datos.subtitulo"
                                class="max-w-xl text-lg opacity-80"
                            >
                                {{ seccion.datos.subtitulo }}
                            </p>
                            <div class="flex flex-wrap gap-3">
                                <template
                                    v-for="(cta, i) in [
                                        seccion.datos.ctaPrimario,
                                        seccion.datos.ctaSecundario,
                                    ]"
                                    :key="i"
                                >
                                    <component
                                        :is="esInterno(cta) ? Link : 'a'"
                                        v-if="cta"
                                        :href="cta.url"
                                        class="inline-flex h-10 items-center rounded-md border border-current px-4 text-sm font-medium"
                                        >{{ cta.texto }}</component
                                    >
                                </template>
                            </div>
                        </div>
                        <div
                            v-if="seccion.datos.medioRespaldo"
                            class="aspect-[4/3] overflow-hidden rounded-md"
                        >
                            <ImagenMedio
                                :medio="seccion.datos.medioRespaldo"
                                carga="eager"
                                sizes="(min-width: 1024px) 50vw, 100vw"
                                clase="h-full w-full"
                            />
                        </div>
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'manifiesto'">
                    <div class="grid gap-10 lg:grid-cols-[2fr_1fr]">
                        <p
                            class="text-2xl leading-snug whitespace-pre-line sm:text-3xl"
                        >
                            {{ seccion.datos.texto }}
                        </p>
                        <div
                            v-if="seccion.datos.medio"
                            class="overflow-hidden rounded-md"
                        >
                            <ImagenMedio
                                :medio="seccion.datos.medio"
                                clase="h-full w-full"
                            />
                        </div>
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'indice_lineas'">
                    <h2
                        v-if="seccion.datos.titulo"
                        class="mb-8 text-2xl font-semibold"
                    >
                        {{ seccion.datos.titulo }}
                    </h2>
                    <ul class="divide-y border-y border-current/20">
                        <li
                            v-for="linea in seccion.datos.lineas"
                            :key="linea.id"
                            class="grid gap-2 py-5 sm:grid-cols-[1fr_2fr]"
                        >
                            <h3 class="text-xl font-medium">
                                <Link
                                    v-if="linea.url"
                                    :href="linea.url"
                                    class="hover:underline"
                                    >{{ linea.titulo }}</Link
                                >
                                <span v-else>{{ linea.titulo }}</span>
                            </h3>
                            <p class="opacity-80">{{ linea.resumen }}</p>
                        </li>
                    </ul>
                </template>

                <template v-else-if="seccion.tipo === 'marquee'">
                    <p class="text-3xl font-semibold sm:text-5xl">
                        {{ seccion.datos.lineaSolida }}
                    </p>
                    <p class="text-3xl font-semibold opacity-60 sm:text-5xl">
                        {{ seccion.datos.lineaContorno }}
                    </p>
                </template>

                <template v-else-if="seccion.tipo === 'proceso'">
                    <h2
                        v-if="seccion.datos.titulo"
                        class="mb-8 text-2xl font-semibold"
                    >
                        {{ seccion.datos.titulo }}
                    </h2>
                    <ol class="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                        <li
                            v-for="escena in seccion.datos.escenas"
                            :key="escena.id"
                            class="flex flex-col gap-2"
                        >
                            <div
                                v-if="escena.medio"
                                class="aspect-square overflow-hidden rounded-md"
                            >
                                <ImagenMedio
                                    :medio="escena.medio"
                                    clase="h-full w-full"
                                />
                            </div>
                            <h3 class="text-lg font-semibold">
                                {{ escena.palabra }}
                            </h3>
                            <p class="text-sm opacity-80">{{ escena.frase }}</p>
                        </li>
                    </ol>
                </template>

                <template v-else-if="seccion.tipo === 'productos'">
                    <div
                        class="mb-8 flex flex-wrap items-end justify-between gap-4"
                    >
                        <div class="flex flex-col gap-2">
                            <h2 class="text-2xl font-semibold">
                                {{ seccion.datos.titulo }}
                            </h2>
                            <p
                                v-if="seccion.datos.texto"
                                class="max-w-xl opacity-80"
                            >
                                {{ seccion.datos.texto }}
                            </p>
                        </div>
                        <component
                            :is="esInterno(seccion.datos.enlace) ? Link : 'a'"
                            v-if="seccion.datos.enlace"
                            :href="seccion.datos.enlace.url"
                            class="text-sm font-medium underline underline-offset-4"
                            >{{ seccion.datos.enlace.texto }}</component
                        >
                    </div>
                    <div
                        class="grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-3 lg:grid-cols-4"
                    >
                        <TarjetaProducto
                            v-for="producto in seccion.datos.productos"
                            :key="producto.id"
                            :producto="producto"
                        />
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'colecciones'">
                    <h2 class="mb-8 text-2xl font-semibold">
                        {{ seccion.datos.titulo }}
                    </h2>
                    <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="coleccion in seccion.datos.colecciones"
                            :key="coleccion.id"
                        >
                            <Link
                                :href="coleccion.url"
                                class="flex flex-col gap-3 hover:underline"
                            >
                                <div
                                    v-if="coleccion.medio"
                                    class="aspect-[4/3] overflow-hidden rounded-md"
                                >
                                    <ImagenMedio
                                        :medio="coleccion.medio"
                                        clase="h-full w-full"
                                    />
                                </div>
                                <span class="text-lg font-medium">{{
                                    coleccion.nombre
                                }}</span>
                            </Link>
                        </li>
                    </ul>
                </template>

                <template v-else-if="seccion.tipo === 'texto_medio'">
                    <div
                        class="grid items-center gap-10 lg:grid-cols-2"
                        :class="{
                            'lg:[&>*:first-child]:order-2':
                                seccion.variante === 'medio_izquierda',
                        }"
                    >
                        <div class="flex flex-col gap-4">
                            <h2 class="text-2xl font-semibold">
                                {{ seccion.datos.titulo }}
                            </h2>
                            <p class="whitespace-pre-line opacity-80">
                                {{ seccion.datos.texto }}
                            </p>
                            <component
                                :is="
                                    esInterno(seccion.datos.enlace) ? Link : 'a'
                                "
                                v-if="seccion.datos.enlace"
                                :href="seccion.datos.enlace.url"
                                class="text-sm font-medium underline underline-offset-4"
                                >{{ seccion.datos.enlace.texto }}</component
                            >
                        </div>
                        <div
                            v-if="seccion.datos.medio"
                            class="overflow-hidden rounded-md"
                        >
                            <ImagenMedio
                                :medio="seccion.datos.medio"
                                clase="h-full w-full"
                            />
                        </div>
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'preguntas'">
                    <h2 class="mb-8 text-2xl font-semibold">
                        {{ seccion.datos.titulo }}
                    </h2>
                    <div class="divide-y border-y border-current/20">
                        <details
                            v-for="pregunta in seccion.datos.preguntas"
                            :key="pregunta.id"
                            class="py-4"
                        >
                            <summary class="cursor-pointer font-medium">
                                {{ pregunta.pregunta }}
                            </summary>
                            <p class="mt-3 whitespace-pre-line opacity-80">
                                {{ pregunta.respuesta }}
                            </p>
                        </details>
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'llamado'">
                    <div class="flex flex-col items-start gap-4">
                        <h2 class="text-3xl font-semibold">
                            {{ seccion.datos.titulo }}
                        </h2>
                        <p
                            v-if="seccion.datos.texto"
                            class="max-w-xl opacity-80"
                        >
                            {{ seccion.datos.texto }}
                        </p>
                        <div class="flex flex-wrap gap-3">
                            <template
                                v-for="(cta, i) in [
                                    seccion.datos.ctaPrimario,
                                    seccion.datos.ctaSecundario,
                                ]"
                                :key="i"
                            >
                                <component
                                    :is="esInterno(cta) ? Link : 'a'"
                                    v-if="cta"
                                    :href="cta.url"
                                    class="inline-flex h-10 items-center rounded-md border border-current px-4 text-sm font-medium"
                                    >{{ cta.texto }}</component
                                >
                            </template>
                        </div>
                    </div>
                </template>

                <template v-else-if="seccion.tipo === 'texto_largo'">
                    <article
                        class="mx-auto flex flex-col gap-6"
                        :class="
                            seccion.variante === 'amplio'
                                ? 'max-w-4xl'
                                : 'max-w-2xl'
                        "
                    >
                        <h2
                            v-if="seccion.datos.titulo"
                            class="text-2xl font-semibold"
                        >
                            {{ seccion.datos.titulo }}
                        </h2>
                        <!-- HTML convertido de markdown y saneado con lista blanca en el servidor (MarkdownRestringido). -->
                        <div
                            class="contenido-markdown flex flex-col gap-4 leading-relaxed [&_a]:underline [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:text-lg [&_h3]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc"
                            v-html="seccion.datos.html"
                        />
                    </article>
                </template>

                <div
                    v-else-if="seccion.tipo === 'capas'"
                    aria-hidden="true"
                    class="h-24"
                />
            </div>
        </section>
    </div>
</template>
