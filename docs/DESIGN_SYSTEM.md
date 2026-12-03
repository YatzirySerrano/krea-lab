# Sistema de diseño — KREA LAB (ERP)

> **Estado: provisional.** Todavía no existen activos de marca aprobados (logotipo, paleta,
> tipografía). Todo lo marcado como _provisional_ se reemplaza en un solo lugar cuando lleguen.

## Principios

- ERP compacto, denso y legible: prioridad a la lectura de datos, no al marketing.
- Neutros cálidos y grafito; un único acento, usado con moderación.
- Bordes finos (hairline) para separar; sombras solo en elementos flotantes (menús, diálogos, popovers).
- Radios modestos (6 px máximo en contenedores).
- Español de México en toda la interfaz. Íconos de `@lucide/vue`, nunca emoji.

## Dónde vive cada cosa

| Qué                                           | Archivo                                                                                                                |
| --------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Tokens (color, radio, tipografía, movimiento) | `resources/css/app.css`                                                                                                |
| Tipografía alojada                            | `vite.config.ts` → `laravel-vite-plugin/fonts` (`bunny(...)`), servida con `@fonts` en `resources/views/app.blade.php` |
| Marca (wordmark)                              | `resources/js/components/BrandMark.vue`                                                                                |
| Shell del ERP                                 | `resources/js/layouts/AdminLayout.vue`, `resources/js/components/admin/AdminSidebar.vue`                               |
| Navegación                                    | `resources/js/lib/navegacionAdmin.ts`                                                                                  |
| Componentes del ERP                           | `resources/js/components/admin/`                                                                                       |
| Primitivas (shadcn-vue / reka-ui)             | `resources/js/components/ui/`                                                                                          |

## Tokens de color

Definidos como variables CSS en `:root` (claro) y `.dark` (oscuro), expuestos a Tailwind con `@theme inline`.
Los nombres de shadcn (`background`, `foreground`, `primary`, `secondary`, `muted`, `accent`,
`destructive`, `border`, `input`, `ring`, `sidebar-*`, `chart-*`) se conservan.

| Token                                          | Clase Tailwind                              | Uso                                                                                              |
| ---------------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| `--background`                                 | `bg-background`                             | Fondo de la aplicación (neutro cálido)                                                           |
| `--surface`                                    | `bg-surface`                                | Paneles, tablas, secciones                                                                       |
| `--surface-sunken`                             | `bg-surface-sunken`                         | Encabezados de tabla, zonas hundidas                                                             |
| `--foreground`                                 | `text-foreground`                           | Texto principal (grafito)                                                                        |
| `--muted-foreground`                           | `text-muted-foreground`                     | Texto secundario, metadatos                                                                      |
| `--primary`                                    | `bg-primary`                                | Acción principal (grafito)                                                                       |
| `--border` / `--border-strong`                 | `border-border` / `border-border-strong`    | Separadores finos / énfasis                                                                      |
| `--brand` / `--brand-subtle`                   | `bg-brand`, `text-brand`, `bg-brand-subtle` | **Acento provisional** (cobre apagado). Solo indicador de navegación activa y detalles puntuales |
| `--success`, `--warning`, `--danger`, `--info` | `bg-success`, `text-warning`…               | Color sólido del estado (puntos, íconos)                                                         |
| `--*-foreground`                               | `text-success-foreground`…                  | Texto legible del estado sobre `--*-subtle`                                                      |
| `--*-subtle`                                   | `bg-danger-subtle`…                         | Fondo tenue de avisos                                                                            |

`--destructive` es un alias de `--danger`.

### Cambiar a la paleta de marca

1. Editar los valores de `--brand*` (y, si aplica, `--primary*` y neutros) en `:root` y `.dark` de `resources/css/app.css`.
2. Actualizar los colores de fondo inline de `resources/views/app.blade.php` (evitan el destello al cargar; deben coincidir con `--background` claro y oscuro).
3. Actualizar `progress.color` en `resources/js/app.ts` (hoy el acento provisional `oklch(0.54 0.1 48)`).
4. No hay colores literales en los componentes del ERP; no hace falta tocar nada más.

## Tipografía

- **Familia (provisional):** IBM Plex Sans (SIL Open Font License), pesos 400/500/600, subconjuntos
  `latin` + `latin-ext` (cubre á é í ó ú ñ ü ¿ ¡). Se descarga y aloja con `bunny()` de
  `laravel-vite-plugin/fonts` en el build; no se carga desde un CDN en tiempo de ejecución.
- **Números:** cifras tabulares (`tabular-nums`). Se aplican automáticamente en `td`, `th` y cualquier elemento con `data-numerico`.
- **Monoespaciada:** pila del sistema (`font-mono`) para folios, SKU y códigos.

| Rol                               | Clase                                  | Tamaño        |
| --------------------------------- | -------------------------------------- | ------------- |
| Título de página                  | `text-lg font-semibold tracking-tight` | 18 px         |
| Texto de interfaz                 | `text-sm`                              | 14 px         |
| Tablas, descripciones, navegación | `text-compacto`                        | 13 px / 20 px |
| Metadatos                         | `text-xs`                              | 12 px         |
| Etiquetas de grupo, notas         | `text-2xs`                             | 11 px / 16 px |

## Radios y espaciado

- `--radius: 0.375rem` → `rounded-lg` 6 px, `rounded-md` 4 px, `rounded-sm` 2 px.
- Espaciado de Tailwind (múltiplos de 4 px). Página: `px-4 md:px-6`, secciones `py-4`/`py-6`. Filas de tabla: `py-2`.

## Movimiento

| Token                                            | Valor               | Uso                           |
| ------------------------------------------------ | ------------------- | ----------------------------- |
| `--duracion-rapida`                              | 120 ms              | hover, rotación de chevrones  |
| `--duracion-base`                                | 180 ms              | apertura de paneles           |
| `--duracion-lenta`                               | 260 ms              | transiciones mayores (evitar) |
| `ease-estandar` / `ease-entrada` / `ease-salida` | curvas cubic-bezier |                               |

Con `prefers-reduced-motion: reduce` las duraciones pasan a 0 y se anulan animaciones y transiciones globalmente.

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

## Hacer / no hacer

**Hacer**

- Usar tokens (`bg-surface`, `text-muted-foreground`, `border`) en vez de colores literales.
- Separar con `border`/`divide-y`; reservar sombras para capas flotantes.
- Usar `IndicadorEstado` para estados; texto + punto, nunca solo color.
- Mostrar estados vacíos honestos cuando no hay datos.
- Alinear importes a la derecha con cifras tabulares.

**No hacer**

- Degradados morados/azules, brillos, glassmorphism, tarjetas dentro de tarjetas.
- Radios grandes (`rounded-xl` o más) en contenedores.
- Métricas, gráficas o datos inventados.
- Emoji como íconos.
- Enlaces a pantallas que no existen.
- Dibujar o improvisar un logotipo.

## Pendiente de activos de marca

- Logotipo: sustituir el contenido de `BrandMark.vue` por `public/brand/logo.svg` (la API sin props se mantiene). En la barra lateral colapsada no se muestra marca.
- Paleta definitiva (`--brand*`, primario y neutros) y colores inline de `app.blade.php`.
- Tipografía definitiva (`vite.config.ts` + `--font-sans` en `app.css`).
- Favicon e íconos de la app (`public/favicon.*`).
- Color de la barra de progreso de Inertia (`progress.color` en `app.ts`, hoy el acento provisional).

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

| Área         | Layout                                                                                                                                       | Notas                                                                                                                                                                          |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `tienda/*`   | `layouts/StoreLayout.vue`                                                                                                                    | Encabezado con `BrandMark` y accesos de cuenta; pie con datos públicos de `empresa` (solo los configurados). Sin carrito, búsqueda ni categorías hasta que exista el catálogo. |
| `cuenta/*`   | `layouts/AccountLayout.vue`                                                                                                                  | Mismo encabezado y pie; navegación Inicio, Perfil, Seguridad, Apariencia y Cerrar sesión.                                                                                      |
| `settings/*` | `AdminLayout` + `SettingsLayout` si `auth.accesoErp`; si no, `AccountLayout` + `SettingsLayout` con `incrustado` (sin navegación duplicada). |
| `auth/*`     | `AuthLayout` (`AuthSimpleLayout` con `BrandMark`)                                                                                            |                                                                                                                                                                                |

Componentes compartidos: `components/publico/EncabezadoPublico.vue` y `components/publico/PiePublico.vue`.
El resolutor de layouts está en `resources/js/app.ts` y recibe la página (`layout: (name, page) => …`).
