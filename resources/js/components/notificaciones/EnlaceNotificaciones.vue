<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, BellDot } from '@lucide/vue';
import { computed } from 'vue';
import {
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { index } from '@/routes/admin/notificaciones';

const page = usePage();
const { isCurrentUrl } = useCurrentUrl();

const noLeidas = computed(() => page.props.notificacionesNoLeidas ?? 0);
const activo = computed(() => isCurrentUrl(index.url()));
const textoContador = computed(() =>
    noLeidas.value > 99 ? '99+' : String(noLeidas.value),
);
const etiqueta = computed(() =>
    noLeidas.value === 0
        ? 'Notificaciones'
        : `Notificaciones (${noLeidas.value} sin leer)`,
);
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <SidebarMenuButton
                as-child
                size="sm"
                :is-active="activo"
                :tooltip="etiqueta"
                class="h-8 text-[0.8125rem] data-[active=true]:font-medium data-[active=true]:shadow-[inset_2px_0_0_var(--brand)]"
            >
                <Link
                    :href="index()"
                    :aria-label="etiqueta"
                    :aria-current="activo ? 'page' : undefined"
                    data-test="admin-enlace-notificaciones"
                >
                    <BellDot v-if="noLeidas > 0" class="text-brand" />
                    <Bell v-else />
                    <span>Notificaciones</span>
                </Link>
            </SidebarMenuButton>
            <SidebarMenuBadge
                v-if="noLeidas > 0"
                class="bg-brand-subtle text-foreground"
                aria-hidden="true"
            >
                {{ textoContador }}
            </SidebarMenuBadge>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
