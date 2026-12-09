<script setup lang="ts">
import { Share, SquarePlus, Smartphone } from '@lucide/vue';
import { ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useInstallApp } from '@/composables/useInstallApp';

const { canInstall, needsIosInstructions, promptInstall } = useInstallApp();
const showInstructions = ref(false);

const install = async () => {
    if (needsIosInstructions.value) {
        showInstructions.value = true;

        return;
    }

    await promptInstall();
};
</script>

<template>
    <SidebarMenu v-if="canInstall">
        <SidebarMenuItem>
            <SidebarMenuButton
                tooltip="Instalar en el móvil"
                class="h-10 rounded-xl px-3 font-medium hover:bg-brand/10 hover:text-brand-ink dark:hover:bg-highlight/10 dark:hover:text-highlight-ink"
                @click="install"
            >
                <Smartphone class="text-brand-ink dark:text-highlight-ink" />
                <span>Instalar en el móvil</span>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>

    <Dialog v-model:open="showInstructions">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>Añádela a tu pantalla de inicio</DialogTitle>
                <DialogDescription>
                    Se abrirá como una app, a pantalla completa y sin la barra
                    del navegador.
                </DialogDescription>
            </DialogHeader>

            <ol class="space-y-3 text-sm">
                <li class="flex items-start gap-3">
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand/10 font-bold text-brand-ink dark:bg-highlight/15 dark:text-highlight-ink"
                        >1</span
                    >
                    <span class="pt-1">
                        En Safari, toca
                        <Share
                            class="mx-0.5 inline size-4 align-[-0.2em]"
                            aria-label="Compartir"
                        />
                        <strong>Compartir</strong>.
                    </span>
                </li>
                <li class="flex items-start gap-3">
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand/10 font-bold text-brand-ink dark:bg-highlight/15 dark:text-highlight-ink"
                        >2</span
                    >
                    <span class="pt-1">
                        Elige
                        <SquarePlus
                            class="mx-0.5 inline size-4 align-[-0.2em]"
                            aria-hidden="true"
                        />
                        <strong>Añadir a pantalla de inicio</strong>.
                    </span>
                </li>
                <li class="flex items-start gap-3">
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand/10 font-bold text-brand-ink dark:bg-highlight/15 dark:text-highlight-ink"
                        >3</span
                    >
                    <span class="pt-1">
                        Pulsa <strong>Añadir</strong> y abre Clover desde el
                        icono.
                    </span>
                </li>
            </ol>
        </DialogContent>
    </Dialog>
</template>
