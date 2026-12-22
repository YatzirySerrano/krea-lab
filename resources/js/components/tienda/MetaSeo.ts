import { Head } from '@inertiajs/vue3';
import { defineComponent, h } from 'vue';
import type { PropType, VNode } from 'vue';
import type { MetaSeo } from '@/types/contenido';

/**
 * Etiquetas SEO de una página pública: título, descripción, canónica, Open Graph, robots y JSON-LD.
 *
 * Se escribe con funciones de render porque las plantillas de Vue no admiten `<script>`.
 * El JSON-LD llega serializado por el servidor con `JSON_HEX_TAG` (no puede cerrar la etiqueta).
 */
export default defineComponent({
    name: 'MetaSeo',
    props: {
        seo: { type: Object as PropType<MetaSeo>, required: true },
    },
    setup(props) {
        return () => {
            const seo = props.seo;
            const nodos: VNode[] = [
                h('link', {
                    rel: 'canonical',
                    href: seo.canonica,
                    'head-key': 'canonica',
                }),
                h('meta', {
                    name: 'robots',
                    content: seo.indexable
                        ? 'index, follow'
                        : 'noindex, nofollow',
                    'head-key': 'robots',
                }),
                h('meta', {
                    property: 'og:title',
                    content: seo.titulo,
                    'head-key': 'og:title',
                }),
                h('meta', {
                    property: 'og:url',
                    content: seo.canonica,
                    'head-key': 'og:url',
                }),
                h('meta', {
                    property: 'og:type',
                    content: 'website',
                    'head-key': 'og:type',
                }),
                h('meta', {
                    property: 'og:locale',
                    content: 'es_MX',
                    'head-key': 'og:locale',
                }),
                h('meta', {
                    name: 'twitter:card',
                    content: seo.imagen ? 'summary_large_image' : 'summary',
                    'head-key': 'twitter:card',
                }),
            ];

            if (seo.descripcion) {
                nodos.push(
                    h('meta', {
                        name: 'description',
                        content: seo.descripcion,
                        'head-key': 'description',
                    }),
                    h('meta', {
                        property: 'og:description',
                        content: seo.descripcion,
                        'head-key': 'og:description',
                    }),
                );
            }

            if (seo.imagen) {
                nodos.push(
                    h('meta', {
                        property: 'og:image',
                        content: seo.imagen,
                        'head-key': 'og:image',
                    }),
                );
            }

            seo.datosEstructurados.forEach((json, indice) => {
                nodos.push(
                    h(
                        'script',
                        {
                            type: 'application/ld+json',
                            'head-key': `ld-json-${indice}`,
                        },
                        json,
                    ),
                );
            });

            return h(Head, { title: seo.titulo }, () => nodos);
        };
    },
});
