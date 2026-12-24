<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Palette, Settings, ShieldCheck, UserRound } from '@lucide/vue';
import PhotoHero from '@/components/PhotoHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: editProfile(),
        icon: UserRound,
    },
    {
        title: 'Seguridad',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'Apariencia',
        href: editAppearance(),
        icon: Palette,
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div
        class="clover-premium mx-auto w-full max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <PhotoHero
            class="mb-4 sm:mb-8"
            title="Ajustes"
            subtitle="Perfil, seguridad y apariencia."
            kicker="Cuenta"
            :icon="Settings"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <!-- En móvil, pestañas en una fila; en escritorio, menú lateral. -->
                <nav
                    class="flex flex-wrap gap-1 rounded-xl bg-muted p-1 lg:flex-col lg:flex-nowrap lg:gap-1 lg:bg-transparent lg:p-0"
                    aria-label="Ajustes"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'h-auto min-h-10 min-w-fit flex-1 basis-0 justify-center gap-1.5 px-2 lg:h-9 lg:min-h-0 lg:w-full lg:flex-none lg:basis-auto lg:justify-start lg:px-3',
                            isCurrentOrParentUrl(item.href)
                                ? 'bg-background font-bold text-brand-ink shadow-xs lg:bg-muted dark:text-highlight-ink'
                                : 'text-zinc-700 lg:text-foreground dark:text-zinc-300',
                        ]"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isCurrentOrParentUrl(item.href)
                                    ? 'page'
                                    : undefined
                            "
                        >
                            <component
                                :is="item.icon"
                                class="h-4 w-4 shrink-0 max-sm:hidden"
                                aria-hidden="true"
                            />
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <div class="h-6 lg:hidden" aria-hidden="true" />

            <div class="flex-1 md:max-w-2xl">
                <section class="max-w-xl space-y-12">
                    <slot />
                </section>
            </div>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-near-bottom
        />
    </div>
</template>
