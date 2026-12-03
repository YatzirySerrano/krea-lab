<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronsUpDown,
    LogOut,
    Monitor,
    Moon,
    Sun,
    UserCog,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import UserInfo from '@/components/UserInfo.vue';
import { useAppearance } from '@/composables/useAppearance';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { Appearance } from '@/types';

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const { isMobile, state } = useSidebar();
const { appearance, updateAppearance } = useAppearance();

const opcionesApariencia: { valor: Appearance; etiqueta: string }[] = [
    { valor: 'light', etiqueta: 'Claro' },
    { valor: 'dark', etiqueta: 'Oscuro' },
    { valor: 'system', etiqueta: 'Según el sistema' },
];

const iconoApariencia = computed(() => {
    if (appearance.value === 'dark') {
        return Moon;
    }

    return appearance.value === 'light' ? Sun : Monitor;
});

function cambiarApariencia(valor: unknown): void {
    if (valor === 'light' || valor === 'dark' || valor === 'system') {
        updateAppearance(valor);
    }
}

function cerrarSesion(): void {
    router.flushAll();
}
</script>

<template>
    <SidebarMenu v-if="usuario">
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        data-test="admin-menu-usuario"
                    >
                        <UserInfo :user="usuario" />
                        <ChevronsUpDown class="ml-auto size-4 opacity-60" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56"
                    :side="
                        isMobile
                            ? 'bottom'
                            : state === 'collapsed'
                              ? 'right'
                              : 'top'
                    "
                    align="end"
                    :side-offset="4"
                >
                    <DropdownMenuLabel class="p-0 font-normal">
                        <div
                            class="flex items-center gap-2 px-1 py-1.5 text-left text-sm"
                        >
                            <UserInfo :user="usuario" :show-email="true" />
                        </div>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuGroup>
                        <DropdownMenuItem as-child>
                            <Link
                                class="w-full cursor-pointer"
                                :href="edit()"
                                prefetch
                            >
                                <UserCog />
                                Perfil y seguridad
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSub>
                            <DropdownMenuSubTrigger class="gap-2">
                                <component
                                    :is="iconoApariencia"
                                    class="size-4 text-muted-foreground"
                                />
                                Apariencia
                            </DropdownMenuSubTrigger>
                            <DropdownMenuSubContent class="min-w-44">
                                <DropdownMenuRadioGroup
                                    :model-value="appearance"
                                    @update:model-value="cambiarApariencia"
                                >
                                    <DropdownMenuRadioItem
                                        v-for="opcion in opcionesApariencia"
                                        :key="opcion.valor"
                                        :value="opcion.valor"
                                    >
                                        {{ opcion.etiqueta }}
                                    </DropdownMenuRadioItem>
                                </DropdownMenuRadioGroup>
                            </DropdownMenuSubContent>
                        </DropdownMenuSub>
                    </DropdownMenuGroup>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link
                            class="w-full cursor-pointer"
                            :href="logout()"
                            as="button"
                            data-test="admin-cerrar-sesion"
                            @click="cerrarSesion"
                        >
                            <LogOut />
                            Cerrar sesión
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
