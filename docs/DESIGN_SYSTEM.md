# Sistema de diseño — KREA LAB

Identidad definitiva: logotipo oficial, paleta marino / turquesa / verde agua / crema, Outfit + Geist + Geist Mono.
Una sola fuente de verdad: `resources/css/app.css`. Los componentes usan tokens por nombre, nunca colores literales.

## Principios

- **Tienda editorial**: el producto y la fabricación son protagonistas; composiciones asimétricas, retícula de 12
  columnas, contenedor de 1360 px, divisores de 1 px y superficies sólidas. Movimiento con intención, nunca decorativo.
- **ERP compacto y sobrio**: Geist, densidad de datos, la marca solo en navegación, botón primario, estados activos y foco.
  Solo microinteracciones breves.
- **Portal del cliente**: coherente con la tienda (mismo encabezado y pie) pero sin efectos de marketing ni Lenis.
- Español de México en toda la interfaz. Íconos de `@lucide/vue`, nunca emoji.
- Nada comercial dentro de los componentes: los textos llegan por props (contrato `types/contenido.ts`) o desde el ERP.

## Dónde vive cada cosa

| Qué                                                 | Archivo                                                                                                         |
| --------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Tokens (color, superficies, tipografía, movimiento) | `resources/css/app.css`                                                                                         |
| Fuentes alojadas                                    | `vite.config.ts` → `bunny()` de `laravel-vite-plugin/fonts`, servidas con `@fonts` en `app.blade.php`           |
| Fondo inicial, clase `js`, favicon y `theme-color`  | `resources/views/app.blade.php`                                                                                 |
| Logotipo                                            | `public/brand/` (originales y derivados escalados) · componente `components/BrandMark.vue`                      |
| Layout de la tienda, encabezado, menú móvil y pie   | `layouts/StoreLayout.vue`, `components/publico/*`                                                               |
| Navegación pública                                  | `lib/navegacionPublica.ts`                                                                                      |
| Componentes de marca y secciones del CMS            | `components/marca/*`, `components/marca/secciones/*`, escena 3D en `components/marca/escena/`                   |
| Movimiento                                          | `composables/useGsap.ts`, `composables/useSiteMotion.ts`, `composables/useTransicionesPagina.ts`, `directives/` |
| Shell del ERP                                       | `layouts/AdminLayout.vue`, `components/admin/AdminSidebar.vue`                                                  |
| Componentes del ERP / primitivas                    | `components/admin/`, `components/ui/`                                                                           |

## Logotipo

- Archivos oficiales: `public/brand/logo.webp` (940×700, transparente; letras crema, pensado para fondo oscuro),
  `logo-cuadrado.webp` (1254×1254, con fondo marino propio), `icono-512.png`.
- Derivados **escalados** (mismo arte, sin recorte): `logo-160.webp` (215×160) y `logo-cuadrado-128.webp`, servidos por
  `srcset` para no descargar el original en tamaños pequeños. Favicon (`favicon.ico` 16/32/48, `favicon-32.png`) y
  `apple-touch-icon.png` (180) derivan del logotipo cuadrado.
- **Nunca** redibujar, recortar, deformar, recolorear ni reconstruir el logotipo con CSS/SVG/Three.js.
- `BrandMark` (sin props obligatorias):

| Prop        | Tipo                                   | Por omisión  | Notas                                                                   |
| ----------- | -------------------------------------- | ------------ | ----------------------------------------------------------------------- |
| `variante`  | `'completo' \| 'cuadrado'`             | `'completo'` | `cuadrado` para espacios mínimos (barra lateral en modo íconos)         |
| `tamano`    | `'xs' \| 'sm' \| 'md' \| 'lg' \| 'xl'` | `'md'`       | Alturas 28 / 36 / 48 / 64 / 112–128 px                                  |
| `placa`     | `boolean`                              | `true`       | Placa marino detrás del logotipo completo; `false` sobre fondos oscuros |
| `prioridad` | `boolean`                              | `false`      | `eager` + `fetchpriority=high` (encabezado)                             |
| `alt`       | `string`                               | `'KREA LAB'` | `''` si el enlace contenedor ya tiene nombre accesible                  |

- El eslogan («Hecho para ti») usa Geist ligera, separado del logotipo y nunca compitiendo con él. Llega por props
  (`StoreLayout.eslogan`, `AuthSimpleLayout.eslogan`, `datos.eslogan` del hero); el valor por omisión vive solo en los layouts.

## Paleta y tokens de color

Primitivos (el ÚNICO lugar con HEX es el bloque «Primitivos de marca» de `:root`):

| Token CSS                  | Valor                 | Clase Tailwind             | Uso                                                                             |
| -------------------------- | --------------------- | -------------------------- | ------------------------------------------------------------------------------- |
| `--marca-marino`           | `#111627`             | `bg-marino`, `text-marino` | Color principal; texto sobre claro; superficies oscuras                         |
| `--marca-marino-profundo`  | `#0A0E1A`             | `bg-marino-profundo`       | Encabezado, ERP oscuro                                                          |
| `--marca-turquesa`         | `#00DACE`             | `bg-turquesa`              | Acento puntual (botón sobre oscuro, barrido láser). Nunca fondo de texto blanco |
| `--marca-agua`             | `#5CE5DB`             | `text-agua`, `bg-agua`     | Acentos sobre oscuro, barra de lectura, activo en sidebar                       |
| `--marca-crema`            | `#FDE8D5`             | `text-crema`, `bg-crema`   | Texto sobre oscuro; superficie crema                                            |
| `--marca-crema-tenue`      | crema 72 % + marino   | `text-crema-tenue`         | Texto secundario sobre marino                                                   |
| `--marca-fondo-calido`     | `#FDF4EC`             | `bg-fondo-calido`          | Lienzo claro de la tienda                                                       |
| `--marca-fondo-agua`       | `#E4F7F4`             | `bg-fondo-agua`            | Superficie alternativa «agua»                                                   |
| `--marca-blanco`           | `#FFFFFF`             | —                          | Superficie                                                                      |
| `--marca-texto-secundario` | `#4A5268`             | `text-texto-secundario`    | Texto secundario sobre claro                                                    |
| `--marca-verde-profundo`   | `#08766F`             | `text-verde-profundo`      | Acento sobre claro (enlaces, `--brand` claro, foco)                             |
| `--marca-azul-verdoso`     | `#0E6470`             | `text-azul-verdoso`        | Acento sobre la superficie agua                                                 |
| `--marca-borde`            | `rgba(17,22,39,0.12)` | —                          | Bordes de 1 px sobre claro                                                      |

Tokens semánticos (nombres shadcn conservados; API de `components/ui` y `components/admin` intacta):

| Token                       | Claro                      | Oscuro                         |
| --------------------------- | -------------------------- | ------------------------------ |
| `--background`              | fondo cálido 45 % + blanco | marino profundo                |
| `--surface` / `--card`      | blanco                     | marino                         |
| `--surface-sunken`          | fondo cálido               | profundo 70 % + negro          |
| `--foreground`              | marino                     | crema 30 % + blanco            |
| `--muted-foreground`        | texto secundario           | blanco 64 % + marino (#A9ABB1) |
| `--primary` / `-foreground` | marino / blanco            | verde agua / marino            |
| `--brand` / `-foreground`   | verde profundo / blanco    | verde agua / marino            |
| `--brand-subtle`            | fondo agua                 | verde agua 12 % + marino       |
| `--ring`                    | verde profundo             | verde agua                     |
| `--border` / `--input`      | marino 12 % / 24 %         | crema 11 % / 24 %              |
| `--sidebar*`                | marino (en ambos temas)    | profundo 70 % + negro          |

Dentro de la barra lateral (`[data-sidebar='sidebar']`) los neutros se invierten para que los componentes compartidos
(`EnlaceNotificaciones`, `MenuUsuarioAdmin`) sigan siendo legibles sin tocar su código.
Los semánticos de estado (`--success`, `--warning`, `--danger`, `--info` y sus `-foreground`/`-subtle`) no cambian.
`--progress` de Inertia usa `var(--brand)` (`app.ts`). El fondo inline de `app.blade.php` coincide con `--background`.

### Superficies de la tienda

Clases `.superficie-marino | -crema | -blanco | -agua` (coinciden con `superficie` del contrato CMS). Cada una define
`--sup-fondo`, `--sup-texto`, `--sup-texto-2`, `--sup-acento`, `--sup-borde`, `--sup-boton`, `--sup-boton-texto`,
expuestos como `bg-sup-fondo`, `text-sup-texto`, `text-sup-texto-2`, `text-sup-acento`, `border-sup-borde`,
`bg-sup-boton`, `text-sup-boton-texto`. Fuera de una superficie, `:root`/`.dark` dan los valores del lienzo de la tienda.
El lienzo de la tienda es `bg-tienda` / `text-tienda-texto` (fondo cálido en claro, marino profundo en oscuro).

| Superficie | Fondo      | Texto  | Secundario       | Acento         | Botón primario    |
| ---------- | ---------- | ------ | ---------------- | -------------- | ----------------- |
| marino     | marino     | crema  | crema tenue      | verde agua     | turquesa / marino |
| crema      | crema      | marino | texto secundario | verde profundo | marino / crema    |
| blanco     | blanco     | marino | texto secundario | verde profundo | marino / blanco   |
| agua       | fondo agua | marino | texto secundario | azul verdoso   | marino / crema    |

### Contraste (WCAG 2.x, calculado con luminancia relativa)

AA exige 4.5:1 en texto normal y 3:1 en texto grande (≥ 24 px o ≥ 18.7 px en negrita) y componentes.

| Combinación                                 | Ratio |
| ------------------------------------------- | ----- |
| ERP claro: marino / fondo                   | 17.31 |
| ERP claro: texto secundario / fondo         | 7.49  |
| ERP claro: secundario / blanco              | 7.78  |
| ERP claro: botón blanco / marino            | 17.98 |
| ERP claro: verde profundo / fondo           | 5.28  |
| ERP claro: blanco / verde profundo          | 5.48  |
| ERP oscuro: texto / profundo                | 18.27 |
| ERP oscuro: texto / marino                  | 17.06 |
| ERP oscuro: secundario / marino             | 7.83  |
| ERP oscuro: secundario / profundo           | 8.39  |
| ERP oscuro: botón marino / verde agua       | 11.72 |
| Sidebar: crema / marino                     | 15.14 |
| Sidebar: crema tenue / marino               | 8.24  |
| Sidebar: etiquetas de grupo (crema 60 %)    | 6.09  |
| Sidebar: crema / fondo activo               | 12.20 |
| Sidebar: indicador verde agua / marino      | 11.72 |
| Marino: crema / marino                      | 15.14 |
| Marino: verde agua / marino                 | 11.72 |
| Marino: botón marino / turquesa             | 10.21 |
| Crema: marino / crema                       | 15.14 |
| Crema: secundario / crema                   | 6.55  |
| Crema: verde profundo / crema               | 4.61  |
| Crema: botón crema / marino                 | 15.14 |
| Blanco: secundario / blanco                 | 7.78  |
| Blanco: verde profundo / blanco             | 5.48  |
| Agua: marino / agua                         | 16.19 |
| Agua: secundario / agua                     | 7.01  |
| Agua: azul verdoso / agua                   | 6.15  |
| Lienzo claro: secundario / fondo cálido     | 7.16  |
| Lienzo claro: verde profundo / fondo cálido | 5.04  |
| Encabezado: crema tenue / profundo          | 8.83  |
| **Prohibido**: blanco / turquesa            | 1.76  |
| **Prohibido**: turquesa / fondo cálido      | 1.62  |

Los hover de botón (`bg-sup-acento` + `text-sup-fondo`) dan 4.61–12.55. Los títulos inactivos de `IndiceLineas`
(texto al 45 %) son texto grande y superan 3:1.

## Tipografía

| Familia        | Pesos alojados     | Uso                                                                                        |
| -------------- | ------------------ | ------------------------------------------------------------------------------------------ |
| **Outfit**     | 500, 600, 700, 800 | Titulares comerciales (`font-display`, utilidad `titular`): 600/700; 800 puntual           |
| **Geist**      | 300–700            | Interfaz, ERP, formularios, tablas, cuerpo de la tienda (`font-sans`); 300 para el eslogan |
| **Geist Mono** | 400, 500           | SKU, folios, datos técnicos (`font-mono`). Nunca bloques de lectura                        |

Las tres (OFL) se descargan en el build desde Bunny Fonts con `bunny()` y se sirven desde `public/build` (WOFF2,
`font-display: swap`, subconjuntos `latin` + `latin-ext`; precarga solo Geist 400/500 y Outfit 600). Variables:
`--fuente-geist`, `--fuente-outfit`, `--fuente-geist-mono`. Cifras tabulares automáticas en `td`, `th` y `[data-numerico]`.

Escala fluida de la tienda (`clamp()`, mínimo en 390 px → máximo en escritorio):

| Clase            | Rango     | Uso                                  |
| ---------------- | --------- | ------------------------------------ |
| `text-hero`      | 48–100 px | Titular del hero (interlineado 0.96) |
| `text-seccion`   | 32–72 px  | Titulares de sección                 |
| `text-subtitulo` | 24–38 px  | Subtítulos, nombres destacados       |
| `text-comercial` | 16–18 px  | Cuerpo comercial (interlineado 1.6)  |
| `text-tecnico`   | 12–14 px  | Datos técnicos, créditos             |

ERP: `text-sm` (14 px) de interfaz, `text-compacto` (13 px) en tablas, `text-lg` en títulos de página.
La utilidad `titular` aplica Outfit 700, `text-wrap: balance`, `overflow-wrap: break-word` y `hyphens: auto` para que
ningún titular se corte ni provoque scroll horizontal.

## Radios, retícula y espaciado

- `--radius: 0.375rem` → `rounded-lg` 6 px, `rounded-md` 4 px, `rounded-sm` 2 px. Nada de radios grandes.
- Tienda: utilidad `contenedor-tienda` (máx. 1360 px; márgenes 16 / 24 / 40 px), retícula de 12 columnas, divisores de 1 px.
- ERP: múltiplos de 4 px; página `px-4 md:px-6`; filas de tabla `py-2`.
- Objetivos táctiles ≥ 44 px (`min-h-11`, `size-11`) en la tienda.

## Movimiento: tokens

| Token                                            | Valor                                   | Uso                                      |
| ------------------------------------------------ | --------------------------------------- | ---------------------------------------- |
| `--duracion-rapida` / `-base` / `-lenta`         | 120 / 180 / 260 ms                      | ERP: hover, paneles                      |
| `--duracion-micro`                               | 200 ms                                  | Microinteracciones de la tienda          |
| `--duracion-revelado`                            | 900 ms                                  | `v-reveal` (rango permitido 600–1100 ms) |
| `--duracion-imagen`                              | 1400 ms                                 | Revelado de imágenes (≤ 1600 ms)         |
| `--desplazamiento-revelado`                      | 28 px                                   | Traslación de entrada (20–34 px)         |
| `--curva-marca-entrada` → `ease-marca`           | `cubic-bezier(0.22, 1, 0.36, 1)`        | Entradas                                 |
| `--curva-marca-resorte` → `ease-resorte`         | `cubic-bezier(0.34, 1.36, 0.64, 1)`     | Magnetismo, microinteracciones           |
| `ease-estandar` / `ease-entrada` / `ease-salida` | curvas del ERP                          |                                          |
| GSAP                                             | `power3.out` por omisión; scrub 0.5–0.6 |                                          |

Con `prefers-reduced-motion: reduce` todas las duraciones pasan a 0, `v-reveal` revela de inmediato, no hay Lenis,
ni GSAP (salvo componentes que lo pidan explícitamente), ni escena 3D, ni autoplay.

## Dirección creativa y animaciones

**Idea rectora: «capa sobre capa».** KREA LAB fabrica piezas por deposición (impresión 3D) y por sustracción de luz
(grabado láser). La tienda lo cuenta con dos gestos y nada más: el contenido **se deposita** (máscaras que suben,
bandas que se extienden, la pieza 3D que crece capa por capa) y la luz **recorre** (barrido láser). Todo lo demás es
quieto, sólido y legible: marino profundo, crema cálida, turquesa solo como chispa.

- Un momento protagonista por pantalla (el hero, o el proceso), el resto subordinado.
- El movimiento acompaña al desplazamiento; nunca lo secuestra en móvil ni bloquea contenido esencial.
- Sin estética genérica: nada de gradientes morado/azul, esferas luminosas, glassmorphism, tarjetas dentro de tarjetas,
  badges decorativos, numeraciones decorativas, métricas o testimonios inventados.
- La escena 3D es una pieza original (vasija de seis lóbulos torcida), no el logotipo.

### Arquitectura

| Pieza                      | Archivo                                   | Resumen                                                                                                                                                                                                                                                                                                                                                                          |
| -------------------------- | ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Cargador GSAP              | `composables/useGsap.ts`                  | `cargarGsap()` (import dinámico, promesa única, registra ScrollTrigger, `ignoreMobileResize`), `useGsap(raiz, fn, opciones)` con `gsap.context()` acotado y revertido al desmontar, ResizeObserver con debounce que refresca ScrollTrigger. Utilidades `prefiereMovimientoReducido()`, `esEscritorioPunteroFino()`, `esEscritorio()`, `leerToken()`, `refrescarScrollTrigger()`. |
| Desplazamiento suave       | `composables/useSiteMotion.ts`            | Lenis (`lerp 0.1`, `wheelMultiplier 0.9`, anclas con desplazamiento del encabezado) movido por `gsap.ticker` (un solo RAF, `lagSmoothing(0)`) y sincronizado con `ScrollTrigger.update`. Solo `StoreLayout`; nativo en táctil o con movimiento reducido; nunca ERP, portal ni compra.                                                                                            |
| Transiciones entre páginas | `composables/useTransicionesPagina.ts`    | Eventos de Inertia `start` / `navigate` / `finish`: salida fade 120 ms, entrada fade + 6 px 240 ms. Ignora visitas parciales (`only`/`except`), prefetch, `preserveState`/`preserveScroll` y misma ruta. Tras navegar: `lenis.resize()` + `ScrollTrigger.refresh()`.                                                                                                             |
| Revelado                   | `directives/reveal.ts` (`v-reveal`)       | Un IntersectionObserver compartido (`rootMargin` inferior −8 %), una sola vez.                                                                                                                                                                                                                                                                                                   |
| Magnetismo                 | `directives/magnetico.ts` (`v-magnetico`) | 10–20 % de la distancia al centro; solo puntero fino.                                                                                                                                                                                                                                                                                                                            |

Las directivas se registran globalmente en `app.ts` (`registrarDirectivasMarca`).

### API de movimiento

```ts
// Animación acotada al componente; se revierte sola al desmontar.
const raiz = ref<HTMLElement | null>(null);
useGsap(raiz, ({ gsap, raiz, escritorio, punteroFino }) => {
    gsap.from(raiz.querySelectorAll('li'), {
        opacity: 0,
        y: 24,
        stagger: 0.06,
        scrollTrigger: { trigger: raiz, once: true },
    });
});

// Desplazamiento centralizado (Lenis si está activo; nativo si no).
import {
    desplazarA,
    bloquearDesplazamiento,
    liberarDesplazamiento,
} from '@/composables/useSiteMotion';
desplazarA('#preguntas'); // descuenta el encabezado
desplazarA(0, { inmediato: true });
bloquearDesplazamiento('carrito'); // al abrir un drawer/modal en la tienda
liberarDesplazamiento('carrito'); // al cerrarlo
```

`v-reveal`:

```vue
<div v-reveal>…</div>
<!-- up (por omisión) -->
<p v-reveal:fade="{ retraso: 120 }">…</p>
<figure v-reveal:image>…</figure>
<!-- máscara + imagen escala 1.12 → 1 -->
<li v-reveal:up="indice * 80">…</li>
<!-- número = retraso en ms -->
<section v-reveal="false">…</section>
<!-- desactivado (efectos.revelado = false) -->
```

Variantes: `up | fade | left | right | scale | clip | image`. El estado oculto solo existe con la clase `js` en `<html>`
(script inline de `app.blade.php`): sin JavaScript todo es visible.

### Componentes de marca (`components/marca/`)

Todos reciben `seccion` con el tipo exacto del contrato y aplican `superficie`, `ancla` y `efectos`. No contienen textos
comerciales (solo etiquetas de interfaz como «Escena siguiente» o «Sujeto a cotización»).

| Componente               | Props                                                                                                                                    | Cuándo usar / no usar                                                                                                                                                                                                                                                         |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `RenderizadorSecciones`  | `secciones: SeccionContenido[]`                                                                                                          | Páginas del CMS. Un tipo desconocido se omite; una sección con su lista esencial vacía (productos, colecciones, líneas, escenas, imágenes, preguntas) no se muestra. `capas` entre dos superficies distintas es un **puente**.                                                |
| `HeroFabricacion`        | `seccion: SeccionHero`                                                                                                                   | Primera sección de inicio. Pide `encabezadoTransparente` al layout. Titular y CTA siempre visibles.                                                                                                                                                                           |
| `ManifiestoAnimado`      | `seccion: SeccionManifiesto`                                                                                                             | Texto corto de postura. Palabras 0.18 → 1 con scrub; fijado breve si `efectos.fijar`. Estático en móvil.                                                                                                                                                                      |
| `IndiceLineas`           | `seccion: SeccionIndiceLineas`                                                                                                           | Líneas de negocio. Escritorio: lista + foto sticky; móvil: lista con foto.                                                                                                                                                                                                    |
| `MarqueeEditorial`       | `seccion: SeccionMarquee`                                                                                                                | Transición entre bloques. Un marquee por página como máximo.                                                                                                                                                                                                                  |
| `ProcesoFabricacion`     | `seccion: SeccionProceso`                                                                                                                | 3–6 escenas. Fijo en escritorio; manual con pausa en móvil/reducido.                                                                                                                                                                                                          |
| `CapasImpresion`         | `capas?` (6), `grosor?` (6 px), `puente?`                                                                                                | `tipo: 'capas'`. Puente: sobre el fondo del capítulo anterior se depositan 6 bandas a todo el ancho, cada vez más gruesas, del color del siguiente. Úsese a la entrada de capítulos de alto impacto (p. ej. blanco → galería marino). Sin vecinos distintos: bandas de marca. |
| `BarridoLaser`           | `activo?` (true) + slot                                                                                                                  | Solo sobre medios de grabado láser (`barridoLaser`).                                                                                                                                                                                                                          |
| `FotoEditorial`          | `medio: Medio`, `sizes?`, `relacion?`, `prioridad?`, `parallax?`, `revelar?` (true), `ajuste?`, `mostrarCredito?` (true)                 | Toda imagen/video del CMS. `prioridad` solo en el hero. `parallax` nunca en producto. `data-sin-parallax` en un ancestro lo excluye.                                                                                                                                          |
| `TituloRevelado`         | `texto`, `etiqueta?` (`h2`), `modo?` (`palabras`/`lineas`), `escalon?` (60, 40–80 ms), `retraso?`, `animar?`                             | Titulares de sección. Texto completo en `sr-only`; fragmentos `aria-hidden`.                                                                                                                                                                                                  |
| `BotonMagnetico`         | `href?`, `variante?` (`primario`/`secundario`), `externo?`, `magnetico?`, `intensidad?` (0.15), `type?`                                  | CTA editoriales. Nunca en formularios, checkout, ERP ni acciones destructivas.                                                                                                                                                                                                |
| `EnlaceEditorial`        | `enlace: Enlace`                                                                                                                         | Enlaces de texto de sección.                                                                                                                                                                                                                                                  |
| `BarraProgresoLectura`   | —                                                                                                                                        | Ya incluida en `StoreLayout` (`progresoLectura`). Verde agua, 2 px, sin animación propia.                                                                                                                                                                                     |
| `SeccionGaleria`         | `seccion: SeccionGaleria`                                                                                                                | `mosaico` (1–5 fotos asimétricas en 12 columnas, parallax, barrido láser opcional en la principal) · `franja` (fila justificada por relación de aspecto; carrusel nativo en móvil). Sin tarjetas.                                                                             |
| `SeccionPersonalizacion` | `seccion: SeccionPersonalizacion`                                                                                                        | `pasos` (titular, CTA y foto fijos a la izquierda; pasos a la derecha) · `dividida` (foto a sangre fija en la mitad izquierda). Línea de progreso vertical con scrub y marca por paso (`--paso-alcanzado`).                                                                   |
| `SeccionEnvios`          | `seccion: SeccionEnvios`                                                                                                                 | `lista`: métodos del ERP con icono Lucide por tipo; «Desde $X» solo con `costoDesdeCentavos`, tiempo solo si existe. Sin métodos: texto y enlace.                                                                                                                             |
| `secciones/Seccion*`     | `seccion` del tipo correspondiente (`TextoMedio`, `Productos`, `Colecciones`, `Preguntas`, `Llamado`, `TextoLargo`) y `EnvolturaSeccion` | `SeccionTextoLargo` es el ÚNICO lugar con `v-html` (HTML sanitizado por el servidor).                                                                                                                                                                                         |

Variantes reconocidas (nombres canónicos validados por el CMS en el servidor): `texto_medio` → `medio_derecha` (omisión)
| `medio_izquierda`; `productos` → `rejilla` (omisión) | `carrusel` (destacado, con más de dos productos); `galeria` →
`mosaico` (omisión) | `franja`; `personalizacion` → `pasos` (omisión) | `dividida`; `envios` → `lista`. Cualquier otro
valor usa la presentación por omisión.

Ritmo recomendado de la portada: alternar capítulos de alto impacto (hero, manifiesto, galería, proceso) con capítulos
tranquilos (colecciones, productos, envíos) y superficies marino / crema / blanco / agua; nunca dos capítulos seguidos
con la misma superficie y composición. Sin portada publicada, `tienda/Inicio` muestra una portada de marca (logotipo
oficial, eslogan y «Ver catálogo») sobre marino profundo.

Ejemplo de página de la tienda:

```vue
<script setup lang="ts">
import { setLayoutProps } from '@inertiajs/vue3';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import type { PaginaContenido } from '@/types/contenido';

const props = defineProps<{ pagina: PaginaContenido }>();
setLayoutProps({
    encabezadoTransparente: props.pagina.secciones[0]?.tipo === 'hero',
});
</script>

<template>
    <RenderizadorSecciones :secciones="pagina.secciones" />
</template>
```

### Rendimiento

- GSAP, ScrollTrigger, Lenis y three se cargan con `import()` solo en la tienda; el ERP no los descarga.
  `escenaFabricacion` (three) es un chunk aparte (~140 kB gzip) que solo se pide si hay WebGL, escena activa y movimiento permitido.
- Escena 3D: DPR ≤ 1.75 (alta) / 1.5 (baja), sin sombras, 72/44 capas según dispositivo, `setAnimationLoop(null)` fuera
  de pantalla o con la pestaña oculta, y al desmontar `dispose()` de geometrías y materiales, `renderer.dispose()` y
  `forceContextLoss()`.
- Un IntersectionObserver para todos los revelados; ResizeObserver con debounce de 200 ms para refrescar ScrollTrigger.
- Medios: `aspect-ratio` reservado, `loading="lazy"` salvo `prioridad`, `srcset`/`sizes` del CMS; los videos se pausan
  fuera del viewport.
- Animar solo `transform`/`opacity`/`clip-path`; los revelados usan las propiedades individuales `translate`/`scale` para
  no chocar con los `transform` de GSAP; el parallax va en una capa interna distinta de la que se revela.
- **Three.js solo en escritorio** (`esEscritorio()`, ≥ 1024 px) **y con WebGL** (comprobación previa barata en
  `HeroFabricacion`, antes de pedir el chunk). En móvil y tableta el hero usa `medioRespaldo` (o el fondo marino) y
  `escenaFabricacion` no se descarga; con movimiento reducido o `efectos.escena3d = false`, tampoco.
- **Shell del ERP asíncrono**: `AdminLayout` se carga con `defineAsyncComponent` (`app.ts`); `app.blade.php` lo precarga
  (`modulepreload`) solo en `admin/*` y en `settings/*` del personal, sin cascada. Los componentes públicos importan la
  ruta del panel desde `@/actions/.../PanelController`: el índice `@/routes/admin` arrastra las rutas de todos los
  módulos (los índices de Wayfinder no son _tree-shakeable_).
- **Imágenes**: `ImagenMedio`/`FotoEditorial` con `srcset` + `sizes` ajustados al ancho real de la retícula, `width`/`height`
  del medio y `aspect-*` en el contenedor (sin CLS). `prioridad` (`loading="eager"` + `fetchpriority="high"`) solo en la
  imagen principal: hero, primera imagen de la ficha, medio del encabezado del catálogo o las dos primeras tarjetas si no
  hay medio; el resto `lazy`. Las miniaturas de la galería piden `sizes="64px"`.
- **Fuentes**: WOFF2 alojadas con `font-display: swap`; se precargan solo Geist 400/500 y Outfit 600 (las del primer
  pintado). Geist Mono y los demás pesos se cargan bajo demanda.
- **Prefetch de Inertia** (`<Link prefetch>`, al pasar el puntero) en tarjetas de producto, migas, categorías,
  colecciones y accesos a «Ver catálogo».
- **Sin CLS en el encabezado**: la franja de anuncios tiene altura fija (`h-11`) y `StoreLayout` suma esa altura a
  `--altura-encabezado` desde el servidor (SSR) cuando hay anuncios; nada se mide en el cliente.

#### Presupuestos (JS gzip, `npm run build`, medido el 2026-12-22)

Peso de JavaScript del primer pintado: `app.ts` + chunk de la página + sus importaciones estáticas (manifiesto de Vite).
Sin CSS (un solo `app.css`: 151.8 kB, 24.9 kB gzip).

| Página                  | Antes | Ahora | Presupuesto |
| ----------------------- | ----- | ----- | ----------- |
| `tienda/Inicio`         | 226.4 | 149.0 | ≤ 160 kB    |
| `tienda/catalogo/Index` | 221.6 | 141.0 | ≤ 160 kB    |
| `tienda/productos/Show` | 222.0 | 141.2 | ≤ 160 kB    |
| `cuenta/Inicio`         | 216.4 | 135.6 | ≤ 150 kB    |
| `auth/Login`            | —     | 155.3 | ≤ 170 kB    |
| `admin/Panel` (+ shell) | —     | 260.7 | ≤ 300 kB    |

Chunks diferidos (no cuentan en el primer pintado): `escenaFabricacion` (three) 140.1 kB, solo escritorio con WebGL;
`gsap` 27.6 kB + `ScrollTrigger` 17.6 kB + `lenis` 6.9 kB, solo tienda; `AdminLayout` 29.6 kB, solo ERP.
Chunk de entrada `app` 32.4 kB (antes 178.1 kB: incluía el shell del ERP y las rutas de Wayfinder de todos los módulos).
Medición reproducible: recorrer el manifiesto desde `resources/js/app.ts` y `resources/js/pages/<página>.vue` sumando
`imports` (no `dynamicImports`) y comprimir cada archivo con gzip nivel 9.

#### SSR

`npm run build:ssr` genera `bootstrap/ssr/app.js`. Verificado en ejecución el 2026-12-22: el bundle se arrancó en un
puerto temporal (el de `config/inertia.php`, 13714, no se tocó) y se enviaron objetos de página reales a `POST /render`:

- Del servidor local (`php -S`, solo GET): inicio, catálogo, colecciones, búsqueda con y sin resultados, carrito,
  login, registro, recuperación de contraseña y 404 de producto, página, colección y ruta inexistente.
- Generados por la aplicación con datos de fábrica (hero, anuncios, producto, colección, página del CMS): inicio con
  hero, ficha, página del CMS, colección, catálogo, portal (inicio, direcciones, cotizaciones, devoluciones, garantías),
  403, panel y usuarios del ERP y perfil del personal (el shell asíncrono del ERP se renderiza en el servidor).
- Sintéticos: 500 y 503 sin datos compartidos, pedidos y pagos del portal vacíos.

Todos renderizaron sin errores ni accesos a `window`/`document`/`localStorage` en el registro del servidor SSR.
`initializeTheme()`/`updateTheme()` salen si no hay `window`; `useSiteMotion`, `useGsap`, las directivas, el encabezado y
`BarraAnuncios` solo tocan el DOM en `onMounted`, en manejadores de eventos o tras `esNavegador()`. Regla: toda API del
navegador va en un ciclo de vida del cliente o un manejador, nunca en `setup` ni en el nivel del módulo.

## Accesibilidad (WCAG 2.2 AA)

Reglas de la tienda, el portal y las páginas de error (el ERP sigue `components/admin`):

- **Salto al contenido**: primer elemento enfocable de `StoreLayout` y `AccountLayout`; lleva el foco a `#contenido`.
- **Orden de foco** = orden visual. Una tarjeta de producto tiene un solo destino enfocable (el nombre); la imagen enlaza
  con el puntero pero lleva `tabindex="-1"` y `aria-hidden`.
- **Sin trampas de foco**: el menú móvil es un diálogo modal con trampa _intencional_ (Tab/Shift+Tab ciclan dentro),
  Escape cierra y devuelve el foco al botón. La búsqueda del encabezado es un panel no modal (botón con
  `aria-expanded`/`aria-controls`); al abrir enfoca el campo, Escape lo cierra y devuelve el foco; solo existe en el DOM
  mientras está abierto. El carrito es una página (no un cajón), sin trampa.
- **Anuncios** (`BarraAnuncios`): región `aria-label="Anuncios"`; sin rotación automática (2.2.2); con varios, botones
  «Anuncio anterior/siguiente» de 44 px y texto en `aria-live="polite"`. Siempre sólida sobre marino profundo
  (crema tenue 8.83:1), también con el encabezado transparente.
- **Objetivos táctiles ≥ 44 px en móvil** (`min-h-11`/`size-11`/`h-11`): encabezado, menú, navegación del portal,
  filtros del catálogo (cada opción es una fila de 44 px; 32–36 px desde `lg`), paginación, migas, selector de variante,
  botones de error. Los enlaces dentro de un párrafo quedan exentos (2.5.8).
- **Formularios**: cada control con `<label>`; los errores llevan `id` y el control `aria-invalid` + `aria-describedby`
  solo cuando hay error (`AgregarAlCarrito`, `CampoFormulario` en el ERP). Resúmenes de error con `role="alert"`.
- **Estados**: conteo del catálogo en `role="status"`; estados vacíos honestos con `EstadoVacioTienda` (título + qué falta
    - acción si existe); esqueletos con `role="status"` y barras `aria-hidden` en cargas diferidas.
- **Contraste**: solo combinaciones de la tabla de contraste; foco visible `ring-2` en `--ring` (claro) o verde agua
  (sobre marino).
- **Movimiento reducido**: todo visible de inmediato, sin Lenis, sin GSAP, sin escena 3D ni autoplay (ver tabla).
- **Páginas de error** (`pages/errores/Estado.vue`, `App\Support\PaginasError` vía `Inertia::handleExceptionsUsing`):
  403, 404, 419, 429, 500 y 503 (mantenimiento) con encabezado y pie públicos, `h1` propio, `noindex` y una salida
  («Volver a intentar», «Iniciar sesión», «Ir al inicio», «Ver catálogo» en 404). 500 y 503 se sirven sin datos
  compartidos (no tocan la base de datos); 500 muestra la referencia de correlación. Con `APP_DEBUG`, 500 conserva la
  página de depuración. Las solicitudes JSON reciben JSON.

Verificación automática: `tests/Browser/AccesibilidadTest.php` (grupo `browser`): axe-core sin violaciones críticas ni
serias (incluye contraste) en inicio, catálogo, búsqueda vacía, ficha, colecciones, página del CMS, 404 y portal;
salto al contenido; trampa y restauración de foco del menú móvil; búsqueda por teclado; anuncios sobre el hero y en
páginas normales; movimiento reducido; objetivos de 44 px en el encabezado y la navegación del portal; 390 px sin
desbordamiento horizontal en todas las páginas públicas y del portal. Pendiente de revisión humana: lector de
pantalla real (VoiceOver/NVDA) y zoom al 200/400 %.

## Layouts públicos

`StoreLayout` (persistente en `tienda/*`); props de layout (`setLayoutProps`):

| Prop                         | Por omisión                     | Efecto                                                                                |
| ---------------------------- | ------------------------------- | ------------------------------------------------------------------------------------- |
| `encabezadoTransparente`     | `false`                         | El encabezado no tiene fondo hasta 24 px de desplazamiento; el contenido sube bajo él |
| `compra`                     | `false`                         | Carrito/checkout: sin Lenis, sin barra de lectura, encabezado siempre visible         |
| `progresoLectura`            | `true`                          | Barra de lectura                                                                      |
| `eslogan`                    | `'Hecho para ti'`               | Texto del pie                                                                         |
| `busquedaUrl` / `carritoUrl` | `null` (`navegacionPublica.ts`) | Muestran los accesos solo si hay destino                                              |
| `carritoCantidad`            | `null`                          | Contador del carrito                                                                  |

Franja de anuncios (`BarraAnuncios`, anuncios del CMS en la prop compartida `tienda`): 44 px dentro del encabezado fijo,
siempre sólida (también sobre hero transparente), sin rotación automática; con varios anuncios, botones anterior/siguiente
con `aria-live`. `StoreLayout` suma su altura a `--altura-encabezado` desde el servidor (sin medir en el cliente: sin CLS).
Búsqueda: la lupa abre un panel (foco al campo, Escape cierra y devuelve el foco; solo existe en el DOM mientras está abierto).

Encabezado (`EncabezadoPublico`): 72 px de barra (+44 px de anuncios cuando los hay), siempre sobre marino profundo (el logotipo es crema),
indicador de sección activa (línea verde agua), desplegables por clic/hover/teclado (flecha abajo, Escape), «Saltar al
contenido», menú móvil a pantalla completa (`MenuMovilPublico`: diálogo modal, trampa de foco, Escape, restaura el foco y
detiene Lenis). Navegación en `lib/navegacionPublica.ts`: base fija Inicio + Catálogo y, en orden, Personalización,
Impresión 3D, Grabado láser, Nosotros y Contacto (`DESTINOS_EDITORIALES`) **solo si están publicadas**: se detectan en
los enlaces del pie administrable (`tienda.pie.columnas`, que el servidor arma con páginas publicadas) y usan el texto
del ERP. Cuenta: un solo icono (Ingresar o Mi cuenta; «ERP» si hay acceso); registro desde el inicio de sesión y el menú móvil.

Pie (`PiePublico`, marino profundo): logotipo oficial, eslogan, `pie.descripcion`; columnas de `pie.columnas` (respaldo:
navegación base); fila de contacto (correo, teléfono, WhatsApp), horario y dirección (+ mapa) y redes, cada bloque solo
si existe; leyenda legal y © año + nombre comercial.

`AccountLayout`: mismo encabezado (no se oculta) y pie, sin Lenis ni efectos. `AuthSimpleLayout`: panel marino con el
logotipo y el eslogan (prop) a la izquierda, formulario a la derecha (en móvil, banda superior).

## Shell del ERP

- Toda página Inertia cuyo nombre empiece con `admin/` usa `AdminLayout` (registrado en `resources/js/app.ts`).
- Migas de pan: en la página, `defineOptions({ layout: { breadcrumbs: [{ title, href }] } })`.
- Barra lateral colapsable a íconos (atajo `Ctrl/Cmd + B`), grupos plegables con estado recordado en `localStorage` (`krea.admin.navegacion.plegados`). En modo íconos todos los grupos se muestran.
- Menú de usuario: perfil y seguridad, apariencia (claro/oscuro/sistema), cerrar sesión.
- `Toaster` (vue-sonner) abajo a la derecha; los mensajes flash del servidor se muestran con `initializeFlashToast`.

### Navegación (`lib/navegacionAdmin.ts`)

```ts
type ElementoNavegacion = {
    titulo: string;
    href: string;
    icono: LucideIcon;
    permiso: string;
};
type GrupoNavegacion = {
    clave: string;
    titulo: string;
    elementos: ElementoNavegacion[];
};
```

Orden previsto de grupos: Inicio, Comercial, Catálogo, Inventario, Compras, Producción, Finanzas,
Personal, Tienda en línea, Reportes, Seguridad y administración. Solo se agregan pantallas que
existen. Los elementos se filtran con `usePermisos().puede(permiso)` y los grupos vacíos se ocultan.
El elemento activo es la coincidencia de ruta más específica (`/admin/usuarios/5` activa _Usuarios_, no _Panel_).

### Permisos (`composables/usePermisos.ts`)

`usePermisos()` → `{ permisos, roles, accesoErp, puede(permiso), puedeAlguno(permisos[]) }`.
Lee `page.props.auth`. Solo controla visibilidad; el servidor siempre vuelve a autorizar.

## Componentes del ERP (`components/admin/`)

| Componente            | Props                                                                                                                                                                                                                     | Slots / eventos                                      |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| `PageHeader`          | `titulo`, `descripcion?`                                                                                                                                                                                                  | `acciones`, `default` (debajo de la descripción)     |
| `DataTable<T>`        | `columnas: ColumnaTabla[]`, `filas: T[]`, `claveFila?(fila, i)` (por defecto `fila.id`), `tituloVacio?`, `descripcionVacia?`, `etiqueta?` (caption accesible), `alturaMaxima?` (activa scroll vertical y encabezado fijo) | `celda-<clave>` `{ fila, valor, indice }`, `vacio`   |
| `Paginacion`          | `paginador` (JSON de `->paginate()->withQueryString()`)                                                                                                                                                                   | —                                                    |
| `EstadoVacio`         | `titulo`, `descripcion?`, `icono?` (Lucide)                                                                                                                                                                               | `acciones`                                           |
| `IndicadorEstado`     | `etiqueta`, `tono?: 'neutro' \| 'exito' \| 'advertencia' \| 'peligro' \| 'info'`                                                                                                                                          | —                                                    |
| `BarraFiltros`        | `url`, `filtros?` (valores actuales del servidor), `parametroBusqueda?` (`'buscar'`), `placeholder?`, `retraso?` (300 ms)                                                                                                 | `default` `{ aplicar(cambios) }`, `acciones`         |
| `DialogoConfirmacion` | `v-model:open`, `titulo`, `descripcion?`, `textoConfirmar?`, `textoCancelar?`, `tono?: 'neutro' \| 'peligro'`, `procesando?`                                                                                              | `default`; emite `confirmar`, `cancelar`             |
| `CampoFormulario`     | `etiqueta`, `id?`, `error?`, `ayuda?`, `requerido?`, `opcional?`                                                                                                                                                          | `default` `{ id, invalido, describedBy }`            |
| `MenuUsuarioAdmin`    | —                                                                                                                                                                                                                         | —                                                    |
| `SelectorFiltro`      | `v-model` (string), `opciones: OpcionSelector[]`, `etiqueta` (aria-label), `textoTodos?` (`'Todos'`), `id?`                                                                                                               | — (select nativo compacto; valor vacío = sin filtro) |
| `Aviso`               | `tono?: 'info' \| 'advertencia' \| 'peligro'`, `titulo?`                                                                                                                                                                  | `default`                                            |

`ColumnaTabla = { clave, titulo, alineacion?: 'izquierda' | 'centro' | 'derecha', ancho?, ocultarEnMovil?, class? }`.
Las celdas vacías muestran `—`. La tabla hace scroll horizontal en pantallas angostas.
`BarraFiltros` llama `router.get(url, consulta, { preserveState, preserveScroll, replace })`, elimina
parámetros vacíos y reinicia `page`.

Ejemplo:

```vue
<BarraFiltros
    url="/admin/usuarios"
    :filtros="filtros"
    placeholder="Buscar por nombre o correo"
/>
<DataTable :columnas="columnas" :filas="usuarios.data" etiqueta="Usuarios">
    <template #celda-estado="{ fila }">
        <IndicadorEstado :etiqueta="fila.activo ? 'Activo' : 'Inactivo'" :tono="fila.activo ? 'exito' : 'neutro'" />
    </template>
</DataTable>
<Paginacion :paginador="usuarios" />
```

## Primitivas añadidas (`components/ui/`)

`table` (incluye `TableEmpty`), `textarea`, `switch`, `tabs` (estilo subrayado), `popover`. Siguen la
convención shadcn-vue sobre reka-ui; no se agregaron dependencias.

### Esqueletos y marca en el ERP

- Barra lateral marino en ambos temas: logotipo completo (sin placa) + «ERP» en Geist Mono; en modo íconos, el logotipo
  cuadrado. Elemento activo: fondo `sidebar-accent` e indicador de 2 px verde agua.
- `EsqueletoTabla` (`filas?` 6, `columnas?` 5, `etiqueta?`) y `EsqueletoFormulario` (`campos?` 4, `etiqueta?`) para props
  diferidas: `role="status"`, barras decorativas `aria-hidden`.
- Botón primario marino (verde agua en oscuro), foco en `--ring` (verde profundo / verde agua). Animaciones solo breves.

## Hacer / no hacer

**Hacer**

- Usar tokens (`bg-surface`, `text-muted-foreground`, `bg-sup-fondo`, `text-sup-acento`, `bg-marino`) en vez de colores literales.
- Separar con `border`/`divide-y` de 1 px; reservar sombras para capas flotantes.
- Usar `IndicadorEstado` para estados; texto + punto, nunca solo color.
- Mostrar estados vacíos honestos cuando no hay datos; esqueletos para cargas diferidas.
- Alinear importes a la derecha con cifras tabulares.
- Turquesa solo como acento sobre oscuro o con texto marino.

**No hacer**

- Degradados morados/azules, esferas luminosas, glassmorphism, tarjetas dentro de tarjetas, patrones tecnológicos sin significado.
- Radios grandes (`rounded-xl` o más) en contenedores; sombras exageradas.
- Texto blanco sobre turquesa o verde agua; turquesa como color de texto sobre claro.
- Métricas, gráficas, testimonios o datos inventados; badges o numeraciones decorativas.
- Emoji como íconos.
- Enlaces o botones a pantallas que no existen (búsqueda y carrito ocultos hasta tener destino).
- Redibujar, recortar o deformar el logotipo.
- `v-html` fuera de `SeccionTextoLargo`.
- Lenis, magnetismo o efectos de marketing en ERP, portal o checkout.

## Páginas del ERP (Fase 1)

| Página                                              | Notas                                                                                                                             |
| --------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `admin/Panel`                                       | Estado vacío honesto y accesos según permisos.                                                                                    |
| `admin/usuarios/Index`, `admin/usuarios/Formulario` | Filtros buscar/rol/estado; alta y edición en una página; activar/desactivar con motivo en `DialogoConfirmacion`.                  |
| `admin/roles/Index`, `admin/roles/Formulario`       | Catálogo por módulo con selección por módulo; permisos sensibles marcados; roles de sistema en solo lectura; duplicar y eliminar. |
| `admin/auditoria/Index`, `admin/auditoria/Detalle`  | Filtros por módulo, acción, usuario y rango de fechas; comparación anterior/nuevo y contexto JSON.                                |
| `admin/configuracion/Grupo`                         | Campos cifrados como contraseña (vacío = conservar); indicador de cambios sin guardar.                                            |

Las migas de pan dinámicas se declaran con un callback de layout, que también funciona en SSR:
`defineOptions({ layout: (props) => ({ breadcrumbs: [...] }) })`. Evitar `setLayoutProps` para migas: no se refleja en el HTML renderizado en el servidor.

## Tienda y portal del cliente

| Área         | Layout                                                                                                                                       | Notas                                                                                                        |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| `tienda/*`   | `layouts/StoreLayout.vue`                                                                                                                    | Encabezado marino con logotipo, Lenis, barra de lectura y transiciones; pie con datos públicos de `empresa`. |
| `cuenta/*`   | `layouts/AccountLayout.vue`                                                                                                                  | Mismo encabezado (fijo) y pie; navegación Inicio, Perfil, Seguridad, Apariencia y Cerrar sesión.             |
| `settings/*` | `AdminLayout` + `SettingsLayout` si `auth.accesoErp`; si no, `AccountLayout` + `SettingsLayout` con `incrustado` (sin navegación duplicada). |                                                                                                              |
| `auth/*`     | `AuthLayout` (`AuthSimpleLayout`: panel marino con logotipo y eslogan)                                                                       |                                                                                                              |

Componentes compartidos: `components/publico/EncabezadoPublico.vue`, `MenuMovilPublico.vue` y `PiePublico.vue`.
El resolutor de layouts está en `resources/js/app.ts` y recibe la página (`layout: (name, page) => …`).
