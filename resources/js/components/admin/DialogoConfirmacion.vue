<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

withDefaults(
    defineProps<{
        titulo: string;
        descripcion?: string;
        textoConfirmar?: string;
        textoCancelar?: string;
        tono?: 'neutro' | 'peligro';
        procesando?: boolean;
    }>(),
    {
        textoConfirmar: 'Confirmar',
        textoCancelar: 'Cancelar',
        tono: 'neutro',
        procesando: false,
    },
);

const abierto = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    confirmar: [];
    cancelar: [];
}>();

defineSlots<{
    default?: () => unknown;
}>();

function cancelar(): void {
    abierto.value = false;
    emit('cancelar');
}
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="gap-5 sm:max-w-md" :show-close-button="false">
            <DialogHeader class="gap-1.5">
                <DialogTitle class="text-base">{{ titulo }}</DialogTitle>
                <DialogDescription v-if="descripcion" class="text-compacto">
                    {{ descripcion }}
                </DialogDescription>
            </DialogHeader>

            <slot />

            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="procesando"
                    @click="cancelar"
                >
                    {{ textoCancelar }}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    :variant="tono === 'peligro' ? 'destructive' : 'default'"
                    :disabled="procesando"
                    data-test="dialogo-confirmar"
                    @click="emit('confirmar')"
                >
                    <Spinner v-if="procesando" />
                    {{ textoConfirmar }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
