import type { App } from 'vue';
import { vMagnetico } from '@/directives/magnetico';
import { vReveal } from '@/directives/reveal';

export { vMagnetico, vReveal };

/** Registra las directivas de marca globalmente (`v-reveal`, `v-magnetico`). */
export function registrarDirectivasMarca(app: App): void {
    app.directive('reveal', vReveal);
    app.directive('magnetico', vMagnetico);
}

declare module 'vue' {
    interface GlobalDirectives {
        vReveal: typeof vReveal;
        vMagnetico: typeof vMagnetico;
    }
}
