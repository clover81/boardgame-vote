<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import { problemReportHref } from '@/lib/problem-report';

interface Flash {
    success?: string | null;
    error?: string | null;
}

const page = usePage();

const flash = computed(() => (page.props.flash as Flash | undefined) ?? {});

// Convertir los mensajes de Laravel en notificaciones Sonner.
watch(
    () => [flash.value.success, flash.value.error] as const,
    ([success, error]) => {
        if (error) {
            // Si algo sale mal, avisar queda a un toque, con la página ya apuntada.
            const href = page.props.auth?.user
                ? problemReportHref(page.url)
                : null;

            toast.error('Ha ocurrido un problema', {
                description: error,
                duration: href ? 8000 : 5000,
                action: href
                    ? { label: 'Avisar', onClick: () => router.visit(href) }
                    : undefined,
            });
        } else if (success) {
            toast.success('Todo listo', {
                description: success,
                duration: 4000,
            });
        }
    },
    { immediate: true },
);
</script>

<template>
    <!-- Las notificaciones se muestran mediante Sonner. -->
</template>
