<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import MenuUsuarioAdmin from '@/components/admin/MenuUsuarioAdmin.vue';
import BrandMark from '@/components/BrandMark.vue';
import EnlaceNotificaciones from '@/components/notificaciones/EnlaceNotificaciones.vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePermisos } from '@/composables/usePermisos';
import {
    filtrarNavegacion,
    navegacionAdmin,
    resolverHrefActivo,
} from '@/lib/navegacionAdmin';
import { panel } from '@/routes/admin';

const { puede } = usePermisos();
const { currentUrl } = useCurrentUrl();
const { state, isMobile } = useSidebar();

const grupos = computed(() => filtrarNavegacion(navegacionAdmin, puede));
const hrefActivo = computed(() =>
    resolverHrefActivo(grupos.value, currentUrl.value),
);

const gruposPlegados = useStorage<Record<string, boolean>>(
    'krea.admin.navegacion.plegados',
    {},
);

const soloIconos = computed(
    () => state.value === 'collapsed' && !isMobile.value,
);

function estaAbierto(clave: string): boolean {
    return soloIconos.value || gruposPlegados.value[clave] !== true;
}

function alternarGrupo(clave: string, abierto: boolean): void {
    gruposPlegados.value = { ...gruposPlegados.value, [clave]: !abierto };
}
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader
            class="h-16 flex-row items-center border-b border-sidebar-border px-3 transition-[height] ease-linear group-data-[collapsible=icon]:h-12 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
        >
            <Link
                :href="panel()"
                class="flex min-w-0 items-center gap-2.5 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                :aria-label="soloIconos ? 'KREA LAB · Panel' : undefined"
            >
                <BrandMark
                    v-if="soloIconos"
                    variante="cuadrado"
                    tamano="xs"
                    alt=""
                />
                <template v-else>
                    <BrandMark :placa="false" tamano="sm" />
                    <span
                        class="border-l border-sidebar-border pl-2.5 font-mono text-2xs tracking-wide text-sidebar-foreground/70"
                        >ERP</span
                    >
                </template>
            </Link>
        </SidebarHeader>

        <SidebarContent class="gap-0 py-2">
            <Collapsible
                v-for="grupo in grupos"
                :key="grupo.clave"
                :open="estaAbierto(grupo.clave)"
                as-child
                @update:open="(abierto) => alternarGrupo(grupo.clave, abierto)"
            >
                <SidebarGroup class="py-0.5">
                    <SidebarGroupLabel as-child>
                        <CollapsibleTrigger
                            class="group/titulo h-7 w-full justify-between text-2xs font-medium tracking-wide text-sidebar-foreground/60 uppercase hover:text-sidebar-foreground"
                        >
                            <span class="truncate">{{ grupo.titulo }}</span>
                            <ChevronRight
                                class="size-3.5! transition-transform duration-(--duracion-rapida) ease-estandar group-data-[state=open]/titulo:rotate-90"
                            />
                        </CollapsibleTrigger>
                    </SidebarGroupLabel>
                    <CollapsibleContent
                        class="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down"
                    >
                        <SidebarGroupContent>
                            <SidebarMenu class="gap-px">
                                <SidebarMenuItem
                                    v-for="elemento in grupo.elementos"
                                    :key="elemento.href"
                                >
                                    <SidebarMenuButton
                                        as-child
                                        size="sm"
                                        :is-active="
                                            elemento.href === hrefActivo
                                        "
                                        :tooltip="elemento.titulo"
                                        class="h-8 text-[0.8125rem] data-[active=true]:font-medium data-[active=true]:shadow-[inset_2px_0_0_var(--brand)]"
                                    >
                                        <Link
                                            :href="elemento.href"
                                            :aria-current="
                                                elemento.href === hrefActivo
                                                    ? 'page'
                                                    : undefined
                                            "
                                        >
                                            <component :is="elemento.icono" />
                                            <span>{{ elemento.titulo }}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </CollapsibleContent>
                </SidebarGroup>
            </Collapsible>
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border">
            <EnlaceNotificaciones />
            <MenuUsuarioAdmin />
        </SidebarFooter>
    </Sidebar>
</template>
