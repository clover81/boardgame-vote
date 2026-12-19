<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarPlus, House } from '@lucide/vue';

defineProps<{
    todayLabel: string;
    firstName: string;
    canOrganize: boolean;
}>();
</script>

<template>
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <!-- Misma firma que las cabeceras con foto del resto de páginas. -->
            <div class="flex items-center gap-3">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                    aria-hidden="true"
                >
                    <House class="size-5" />
                </span>
                <div class="min-w-0 leading-tight">
                    <p class="text-sm font-bold text-foreground">
                        Inicio · Clover
                    </p>
                    <p
                        class="text-xs font-semibold text-muted-foreground first-letter:uppercase"
                    >
                        {{ todayLabel }}
                    </p>
                </div>
            </div>
            <h1
                class="mt-4 text-3xl font-black tracking-tight text-foreground sm:text-4xl"
            >
                Hola{{ firstName ? `, ${firstName}` : '' }}
            </h1>
            <p class="mt-1 text-base text-muted-foreground">¿A qué jugamos?</p>
        </div>

        <!-- Al amigo que no organiza ya se le ofrece, discreto, más abajo. -->
        <Link
            v-if="canOrganize"
            href="/meetups/create"
            class="clover-primary hidden h-11 items-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm transition hover:bg-brand-hover sm:inline-flex"
        >
            <CalendarPlus class="size-4 text-highlight" />
            Nueva quedada
        </Link>
    </header>
</template>
