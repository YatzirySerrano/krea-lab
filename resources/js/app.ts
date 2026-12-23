import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { registrarDirectivasMarca } from '@/directives';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AccountLayout from '@/layouts/AccountLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import StoreLayout from '@/layouts/StoreLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'KREA LAB';

// Nonce de la CSP (docs/SECURITY.md §3): Inertia lo aplica a los estilos que inyecta (barra de progreso).
const cspNonce =
    typeof document === 'undefined'
        ? undefined
        : document.querySelector<HTMLMetaElement>('meta[property="csp-nonce"]')
              ?.nonce || undefined;

void createInertiaApp({
    nonce: cspNonce,
    title: (title) => (title ? `${title} · ${appName}` : appName),
    layout: (name, page) => {
        switch (true) {
            case name.startsWith('tienda/'):
                return StoreLayout;
            case name.startsWith('cuenta/'):
                return AccountLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return (page.props as { auth?: { accesoErp?: boolean } }).auth
                    ?.accesoErp === true
                    ? [AdminLayout, SettingsLayout]
                    : [AccountLayout, [SettingsLayout, { incrustado: true }]];
            default:
                return null;
        }
    },
    withApp: (app) => {
        registrarDirectivasMarca(app);
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        // Acento de marca del tema activo (verde profundo en claro, verde agua en oscuro).
        color: 'var(--brand)',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
