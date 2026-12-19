<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { BackLink } from '@/lib/back-link';

defineProps<{
    backLink: BackLink;
    gameName: string;
    readOnly: boolean;
}>();
</script>

<template>
    <div class="mb-6">
        <Link
            data-back-link
            :href="backLink.href"
            class="-my-3 inline-block py-3 text-sm font-medium text-brand-ink hover:underline dark:text-highlight-ink"
        >
            ← {{ backLink.label }}
        </Link>

        <h1
            class="premium-heading mt-4 text-2xl font-black tracking-tight sm:text-3xl"
        >
            Editar juego
        </h1>

        <p class="mt-2 text-zinc-500 dark:text-zinc-400">
            {{ gameName }}
        </p>

        <div
            v-if="readOnly"
            role="status"
            class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
        >
            <p class="font-bold">Ficha compartida: datos protegidos</p>
            <p class="mt-1">
                Este juego también se utiliza en otra cuenta o en su historial.
                Puedes cambiar las colecciones de tu cuenta, pero no los datos
                generales ni las expansiones compartidas.
            </p>
        </div>
    </div>
</template>
