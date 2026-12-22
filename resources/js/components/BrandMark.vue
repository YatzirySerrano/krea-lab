<script setup lang="ts">
import { computed } from 'vue';

/**
 * Logotipo oficial de KREA LAB, usado tal cual desde `public/brand/`.
 * Nunca se redibuja, recorta ni deforma: solo se escala proporcionalmente.
 *
 * El logotipo completo tiene letras crema sobre transparencia: sobre fondos
 * claros se muestra sobre una placa marino (`placa`, activa por omisión).
 */
const props = withDefaults(
    defineProps<{
        /** `completo` (símbolo + KREA LAB + descriptor) o `cuadrado` (versión con fondo propio). */
        variante?: 'completo' | 'cuadrado';
        tamano?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
        /** Placa marino detrás del logotipo completo; desactívala sobre superficies oscuras. */
        placa?: boolean;
        /** Carga prioritaria (encabezados visibles al cargar). */
        prioridad?: boolean;
        alt?: string;
    }>(),
    {
        variante: 'completo',
        tamano: 'md',
        placa: true,
        prioridad: false,
        alt: 'KREA LAB',
    },
);

const alturas = {
    xs: 'h-7',
    sm: 'h-9',
    md: 'h-12',
    lg: 'h-16',
    xl: 'h-28 sm:h-32',
} as const;

/** Altura máxima mostrada en px por tamaño (para `sizes`). */
const alturaPx = { xs: 28, sm: 36, md: 48, lg: 64, xl: 128 } as const;

/** Derivados escalados (mismo arte) para no descargar el original en tamaños pequeños. */
const fuente = computed(() => {
    const alto = alturaPx[props.tamano];

    return props.variante === 'cuadrado'
        ? {
              src: '/brand/logo-cuadrado.webp',
              srcset: '/brand/logo-cuadrado-128.webp 128w, /brand/logo-cuadrado.webp 1254w',
              sizes: `${alto}px`,
              ancho: 1254,
              alto: 1254,
          }
        : {
              src: '/brand/logo.webp',
              srcset: '/brand/logo-160.webp 215w, /brand/logo.webp 940w',
              sizes: `${Math.round(alto * (940 / 700))}px`,
              ancho: 940,
              alto: 700,
          };
});

const conPlaca = computed(() => props.placa && props.variante === 'completo');
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center select-none"
        :class="conPlaca ? 'rounded-md bg-marino px-2 py-1' : ''"
        data-marca
    >
        <img
            :src="fuente.src"
            :srcset="fuente.srcset"
            :sizes="fuente.sizes"
            :width="fuente.ancho"
            :height="fuente.alto"
            :alt="alt"
            :class="[
                alturas[tamano],
                'w-auto max-w-none',
                variante === 'cuadrado' ? 'rounded-sm' : '',
            ]"
            :loading="prioridad ? 'eager' : 'lazy'"
            :fetchpriority="prioridad ? 'high' : 'auto'"
            decoding="async"
            draggable="false"
        />
    </span>
</template>
