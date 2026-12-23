<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/admin/contenido/paginas/secciones';
import type { OpcionSelector } from '@/types';
import type {
    EnlaceDatos,
    OpcionesEditor,
    SeccionEditable,
    TipoSeccionOpcion,
} from '@/types/contenidoAdmin';
import {
    CAMPOS_SECCION,
    ETIQUETAS_EFECTOS,
    ETIQUETAS_VARIANTES,
    FUENTES_PRODUCTOS,
} from './camposSeccion';
import type { CampoSeccion, ElementoLista } from './camposSeccion';
import ListaElementosSeccion from './ListaElementosSeccion.vue';
import SeleccionMultiple from './SeleccionMultiple.vue';
import SelectorMedio from './SelectorMedio.vue';

/**
 * Formulario de una sección según su tipo. Envía en `datos` solo las claves declaradas para el tipo
 * (el servidor rechaza cualquier otra). En edición no envía `tipo`.
 */
const props = defineProps<{
    paginaId: number;
    tipo: TipoSeccionOpcion;
    seccion: SeccionEditable | null;
    superficies: OpcionSelector[];
    /** Prop diferida: `undefined` mientras se carga. */
    opciones: OpcionesEditor | undefined;
    formId: string;
}>();

const emit = defineEmits<{ guardada: [] }>();

type ValorCampo = string | boolean | number[] | EnlaceDatos | ElementoLista[];

function elementosIniciales(
    campo: CampoSeccion,
    dato: unknown,
): ElementoLista[] {
    if (!Array.isArray(dato)) {
        return [];
    }

    return dato.map((elemento: Record<string, unknown>) =>
        campo.clase === 'imagenes'
            ? {
                  a: elemento.medio_id == null ? '' : String(elemento.medio_id),
                  b: typeof elemento.pie === 'string' ? elemento.pie : '',
              }
            : {
                  a: typeof elemento.titulo === 'string' ? elemento.titulo : '',
                  b: typeof elemento.texto === 'string' ? elemento.texto : '',
              },
    );
}

const campos = computed<CampoSeccion[]>(
    () => CAMPOS_SECCION[props.tipo.valor] ?? [],
);

function valorInicial(campo: CampoSeccion, dato: unknown): ValorCampo {
    switch (campo.clase) {
        case 'enlace': {
            const enlace = (dato ?? null) as Partial<EnlaceDatos> | null;

            return { texto: enlace?.texto ?? '', url: enlace?.url ?? '' };
        }
        case 'productos':
        case 'colecciones':
            return Array.isArray(dato) ? dato.map(Number) : [];
        case 'imagenes':
        case 'pasos':
            return elementosIniciales(campo, dato);
        case 'booleano':
            return dato === true;
        case 'fuente':
            return typeof dato === 'string' ? dato : 'destacados';
        case 'entero':
            return dato === null || dato === undefined ? '8' : String(dato);
        case 'medio':
        case 'imagen':
        case 'coleccion':
        case 'categoria':
            return dato === null || dato === undefined ? '' : String(dato);
        default:
            return typeof dato === 'string' ? dato : '';
    }
}

const valores = reactive<Record<string, ValorCampo>>(
    Object.fromEntries(
        campos.value.map((campo) => [
            campo.clave,
            valorInicial(campo, props.seccion?.datos[campo.clave]),
        ]),
    ),
);

const formulario = useForm({
    variante: props.seccion?.variante ?? props.tipo.variantes[0] ?? '',
    ancla: props.seccion?.ancla ?? '',
    superficie:
        props.seccion?.superficie ?? props.superficies[0]?.valor ?? 'crema',
    visible: props.seccion?.visible ?? true,
    efectos: Object.fromEntries(
        props.tipo.efectos.map((efecto) => [
            efecto,
            props.seccion?.efectos[efecto] ?? efecto === 'revelado',
        ]),
    ) as Record<string, boolean>,
});

const errores = computed(
    () => formulario.errors as Record<string, string | undefined>,
);

const opcionesVariante = computed<OpcionSelector[]>(() =>
    props.tipo.variantes.map((variante) => ({
        valor: variante,
        etiqueta: ETIQUETAS_VARIANTES[variante] ?? variante,
    })),
);

const opcionesColecciones = computed<OpcionSelector[]>(() =>
    (props.opciones?.colecciones ?? []).map((opcion) => ({
        valor: String(opcion.id),
        etiqueta: opcion.nombre,
    })),
);

const opcionesCategorias = computed<OpcionSelector[]>(() =>
    (props.opciones?.categorias ?? []).map((opcion) => ({
        valor: String(opcion.id),
        etiqueta: opcion.nombre,
    })),
);

function visibleCampo(campo: CampoSeccion): boolean {
    return campo.siFuente === undefined || valores.fuente === campo.siFuente;
}

function texto(clave: string): string {
    const valor = valores[clave];

    return typeof valor === 'string' ? valor : '';
}

function asignarTexto(clave: string, valor: unknown): void {
    valores[clave] = valor === null || valor === undefined ? '' : String(valor);
}

function enlace(clave: string): EnlaceDatos {
    return valores[clave] as EnlaceDatos;
}

function lista(clave: string): number[] {
    const valor = valores[clave];

    return Array.isArray(valor) ? (valor as number[]) : [];
}

function elementos(clave: string): ElementoLista[] {
    const valor = valores[clave];

    return Array.isArray(valor) ? (valor as ElementoLista[]) : [];
}

function serializarElementos(campo: CampoSeccion): Record<string, unknown>[] {
    return elementos(campo.clave)
        .filter(
            (elemento) => elemento.a.trim() !== '' || elemento.b.trim() !== '',
        )
        .map((elemento) =>
            campo.clase === 'imagenes'
                ? {
                      medio_id: elemento.a === '' ? null : Number(elemento.a),
                      pie: elemento.b.trim() === '' ? null : elemento.b.trim(),
                  }
                : { titulo: elemento.a.trim(), texto: elemento.b.trim() },
        );
}

function serializar(): Record<string, unknown> {
    const datos: Record<string, unknown> = {};

    for (const campo of campos.value) {
        const valor = valores[campo.clave];
        const aplica = visibleCampo(campo);

        switch (campo.clase) {
            case 'enlace': {
                const actual = valor as EnlaceDatos;
                datos[campo.clave] =
                    actual.texto.trim() === '' && actual.url.trim() === ''
                        ? null
                        : {
                              texto: actual.texto.trim(),
                              url: actual.url.trim(),
                          };
                break;
            }
            case 'productos':
            case 'colecciones':
                datos[campo.clave] = aplica ? lista(campo.clave) : [];
                break;
            case 'imagenes':
            case 'pasos':
                datos[campo.clave] = serializarElementos(campo);
                break;
            case 'booleano':
                datos[campo.clave] = valor === true;
                break;
            case 'medio':
            case 'imagen':
            case 'coleccion':
            case 'categoria':
            case 'entero':
                datos[campo.clave] =
                    aplica && texto(campo.clave) !== ''
                        ? Number(texto(campo.clave))
                        : null;
                break;
            default:
                datos[campo.clave] =
                    texto(campo.clave).trim() === ''
                        ? null
                        : texto(campo.clave).trim();
        }
    }

    return datos;
}

function guardar(): void {
    const seccion = props.seccion;

    formulario.transform((datos) => ({
        ...datos,
        ancla: datos.ancla.trim() === '' ? null : datos.ancla.trim(),
        datos: serializar(),
        ...(seccion ? {} : { tipo: props.tipo.valor }),
    }));

    const opciones = {
        preserveScroll: true,
        onSuccess: () => emit('guardada'),
    };

    if (seccion) {
        formulario.put(
            update.url({ pagina: props.paginaId, seccion: seccion.id }),
            opciones,
        );
    } else {
        formulario.post(store.url(props.paginaId), opciones);
    }
}
</script>

<template>
    <form
        :id="formId"
        class="grid gap-4 sm:grid-cols-2"
        novalidate
        @submit.prevent="guardar"
    >
        <template v-for="campo in campos" :key="campo.clave">
            <template v-if="visibleCampo(campo)">
                <fieldset
                    v-if="campo.clase === 'enlace'"
                    class="grid gap-2 rounded-md border p-3 sm:col-span-2 sm:grid-cols-2"
                >
                    <legend class="px-1 text-xs font-medium text-foreground">
                        {{ campo.etiqueta }}
                        <span class="font-normal text-muted-foreground"
                            >(opcional)</span
                        >
                    </legend>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Texto"
                        :error="errores[`datos.${campo.clave}.texto`]"
                    >
                        <Input
                            :id="id"
                            v-model="enlace(campo.clave).texto"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Destino"
                        :error="
                            errores[`datos.${campo.clave}.url`] ??
                            errores[`datos.${campo.clave}`]
                        "
                        ayuda="Ruta interna (/catalogo), un enlace https, mailto: o tel:"
                    >
                        <Input
                            :id="id"
                            v-model="enlace(campo.clave).url"
                            maxlength="255"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                </fieldset>

                <label
                    v-else-if="campo.clase === 'booleano'"
                    class="flex items-center gap-2 text-compacto sm:col-span-2"
                >
                    <Checkbox
                        :model-value="valores[campo.clave] === true"
                        @update:model-value="
                            (marcado) =>
                                (valores[campo.clave] = marcado === true)
                        "
                    />
                    {{ campo.etiqueta }}
                </label>

                <CampoFormulario
                    v-else
                    v-slot="{ id, invalido, describedBy }"
                    :etiqueta="campo.etiqueta"
                    :error="
                        errores[`datos.${campo.clave}`] ??
                        errores[`datos.${campo.clave}.0`]
                    "
                    :ayuda="campo.ayuda"
                    :requerido="campo.requerido"
                    :opcional="!campo.requerido && campo.clase !== 'fuente'"
                    :class="
                        [
                            'parrafo',
                            'markdown',
                            'productos',
                            'colecciones',
                            'imagenes',
                            'pasos',
                        ].includes(campo.clase)
                            ? 'sm:col-span-2'
                            : undefined
                    "
                >
                    <Input
                        v-if="campo.clase === 'texto'"
                        :id="id"
                        :model-value="texto(campo.clave)"
                        @update:model-value="
                            (v) => asignarTexto(campo.clave, v)
                        "
                        :maxlength="campo.maximo"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                    <Textarea
                        v-else-if="
                            campo.clase === 'parrafo' ||
                            campo.clase === 'markdown'
                        "
                        :id="id"
                        :model-value="texto(campo.clave)"
                        @update:model-value="
                            (v) => asignarTexto(campo.clave, v)
                        "
                        :rows="campo.clase === 'markdown' ? 12 : 3"
                        :maxlength="campo.maximo"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[
                            'md:text-compacto',
                            campo.clase === 'markdown' ? 'font-mono' : '',
                        ]"
                    />
                    <SelectorMedio
                        v-else-if="
                            campo.clase === 'medio' || campo.clase === 'imagen'
                        "
                        :id="id"
                        :model-value="texto(campo.clave)"
                        @update:model-value="
                            (v) => asignarTexto(campo.clave, v)
                        "
                        :medios="opciones?.medios"
                        :solo-imagenes="campo.clase === 'imagen'"
                        :invalido="invalido"
                        :described-by="describedBy"
                    />
                    <CampoSelect
                        v-else-if="campo.clase === 'fuente'"
                        :id="id"
                        :model-value="texto(campo.clave)"
                        @update:model-value="
                            (v) => asignarTexto(campo.clave, v)
                        "
                        :opciones="FUENTES_PRODUCTOS"
                        :invalido="invalido"
                        :described-by="describedBy"
                    />
                    <template
                        v-else-if="
                            campo.clase === 'coleccion' ||
                            campo.clase === 'categoria'
                        "
                    >
                        <Skeleton
                            v-if="opciones === undefined"
                            class="h-8 w-full animate-pulse"
                        />
                        <CampoSelect
                            v-else
                            :id="id"
                            :model-value="texto(campo.clave)"
                            @update:model-value="
                                (v) => asignarTexto(campo.clave, v)
                            "
                            :opciones="
                                campo.clase === 'coleccion'
                                    ? opcionesColecciones
                                    : opcionesCategorias
                            "
                            texto-vacio="Elige una opción"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </template>
                    <SeleccionMultiple
                        v-else-if="
                            campo.clase === 'productos' ||
                            campo.clase === 'colecciones'
                        "
                        :id="id"
                        :model-value="lista(campo.clave)"
                        @update:model-value="(v) => (valores[campo.clave] = v)"
                        :opciones="
                            campo.clase === 'productos'
                                ? opciones?.productos
                                : opciones?.colecciones
                        "
                        :maximo="campo.clase === 'productos' ? 24 : 12"
                        :described-by="describedBy"
                    />
                    <ListaElementosSeccion
                        v-else-if="
                            campo.clase === 'imagenes' ||
                            campo.clase === 'pasos'
                        "
                        :model-value="elementos(campo.clave)"
                        @update:model-value="(v) => (valores[campo.clave] = v)"
                        :clase="campo.clase"
                        :clave="campo.clave"
                        :maximo-elementos="campo.maximoElementos ?? 5"
                        :maximo-texto="campo.maximo ?? 200"
                        :medios="opciones?.medios"
                        :errores="errores"
                        :described-by="describedBy"
                    />
                    <Input
                        v-else-if="campo.clase === 'entero'"
                        :id="id"
                        :model-value="texto(campo.clave)"
                        @update:model-value="
                            (v) => asignarTexto(campo.clave, v)
                        "
                        type="number"
                        min="1"
                        :max="campo.maximo"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                    />
                </CampoFormulario>
            </template>
        </template>

        <p
            v-if="campos.length === 0"
            class="text-compacto text-muted-foreground sm:col-span-2"
        >
            Esta sección es decorativa y no tiene contenido editable.
        </p>

        <div class="grid gap-4 border-t pt-4 sm:col-span-2 sm:grid-cols-3">
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Variante"
                :error="errores.variante"
                requerido
            >
                <CampoSelect
                    :id="id"
                    v-model="formulario.variante"
                    :opciones="opcionesVariante"
                    :invalido="invalido"
                    :described-by="describedBy"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Superficie"
                :error="errores.superficie"
                requerido
            >
                <CampoSelect
                    :id="id"
                    v-model="formulario.superficie"
                    :opciones="superficies"
                    :invalido="invalido"
                    :described-by="describedBy"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Ancla"
                :error="errores.ancla"
                ayuda="Minúsculas, números y guiones."
                opcional
            >
                <Input
                    :id="id"
                    v-model="formulario.ancla"
                    maxlength="60"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="h-8 font-mono md:text-compacto"
                />
            </CampoFormulario>
        </div>

        <fieldset class="flex flex-wrap gap-x-5 gap-y-2 sm:col-span-2">
            <legend class="mb-1.5 text-xs font-medium text-foreground">
                Efectos
            </legend>
            <label
                v-for="efecto in tipo.efectos"
                :key="efecto"
                class="flex items-center gap-2 text-compacto"
            >
                <Checkbox
                    :model-value="formulario.efectos[efecto] === true"
                    @update:model-value="
                        (marcado) =>
                            (formulario.efectos[efecto] = marcado === true)
                    "
                />
                {{ ETIQUETAS_EFECTOS[efecto] ?? efecto }}
            </label>
            <p
                v-if="errores.efectos"
                class="w-full text-xs text-danger-foreground"
            >
                {{ errores.efectos }}
            </p>
        </fieldset>

        <label class="flex items-center gap-2 text-compacto sm:col-span-2">
            <Checkbox v-model="formulario.visible" />
            Visible (las secciones ocultas no se publican)
        </label>

        <div class="flex justify-end sm:col-span-2">
            <Button type="submit" size="sm" :disabled="formulario.processing">
                <Spinner v-if="formulario.processing" />
                {{ seccion ? 'Guardar en borrador' : 'Agregar al borrador' }}
            </Button>
        </div>
    </form>
</template>
