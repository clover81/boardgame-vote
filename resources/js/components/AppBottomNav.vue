<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarHeart, Gamepad2, History, Menu, Vote } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';
import { useSidebar } from '@/components/ui/sidebar';

type Tab = { label: string; href: string; icon: LucideIcon };

// Lo que más se usa desde el móvil, a un toque. El resto vive en "Más",
// que abre el menú lateral completo.
const tabs: Tab[] = [
    { label: 'Quedadas', href: '/meetups', icon: CalendarHeart },
    { label: 'Votaciones', href: '/polls', icon: Vote },
    { label: 'Partidas', href: '/plays', icon: History },
    { label: 'Colección', href: '/games', icon: Gamepad2 },
];

const page = usePage();
const { openMobile, setOpenMobile } = useSidebar();

const path = computed(() => page.url.split(/[?#]/)[0]);

const isActive = (tab: Tab): boolean =>
    path.value === tab.href || path.value.startsWith(`${tab.href}/`);

const moreActive = computed(
    () => openMobile.value || !tabs.some((tab) => isActive(tab)),
);
</script>

<template>
    <nav
        aria-label="Navegación principal"
        class="app-bottom-nav fixed inset-x-0 bottom-0 z-30 border-t border-border/70 bg-background/90 pb-[env(safe-area-inset-bottom)] backdrop-blur-lg supports-[backdrop-filter]:bg-background/75 md:hidden"
    >
        <ul class="mx-auto grid h-16 max-w-lg grid-cols-5">
            <li v-for="tab in tabs" :key="tab.href">
                <Link
                    :href="tab.href"
                    :aria-current="isActive(tab) ? 'page' : undefined"
                    class="group relative flex h-full flex-col items-center justify-center gap-1 text-[11px] font-semibold text-muted-foreground transition-colors focus-visible:outline-none aria-[current=page]:text-brand-ink dark:aria-[current=page]:text-highlight-ink"
                >
                    <span
                        class="flex h-7 w-12 items-center justify-center rounded-full transition-colors group-focus-visible:ring-2 group-focus-visible:ring-brand group-aria-[current=page]:bg-brand/10 dark:group-aria-[current=page]:bg-highlight/15"
                    >
                        <component
                            :is="tab.icon"
                            class="size-5"
                            :stroke-width="isActive(tab) ? 2.4 : 2"
                        />
                    </span>
                    <span class="leading-none">{{ tab.label }}</span>
                </Link>
            </li>
            <li>
                <button
                    type="button"
                    :aria-expanded="openMobile"
                    :data-active="moreActive ? 'true' : undefined"
                    class="group flex h-full w-full flex-col items-center justify-center gap-1 text-[11px] font-semibold text-muted-foreground transition-colors focus-visible:outline-none data-[active=true]:text-brand-ink dark:data-[active=true]:text-highlight-ink"
                    @click="setOpenMobile(!openMobile)"
                >
                    <span
                        class="flex h-7 w-12 items-center justify-center rounded-full transition-colors group-focus-visible:ring-2 group-focus-visible:ring-brand group-data-[active=true]:bg-brand/10 dark:group-data-[active=true]:bg-highlight/15"
                    >
                        <Menu class="size-5" />
                    </span>
                    <span class="leading-none">Más</span>
                </button>
            </li>
        </ul>
    </nav>
</template>
