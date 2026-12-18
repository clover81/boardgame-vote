<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    FolderUser,
    Globe2,
    LockKeyhole,
    MoreHorizontal,
    Star,
    Trash2,
} from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

defineProps<{
    collection: {
        id: number;
        name: string;
        is_default: boolean;
        is_public: boolean;
        games_count: number;
    };
    changingVisibility: boolean;
    syncInProgress: boolean;
}>();

const emit = defineEmits<{
    openGames: [event: MouseEvent];
    makeDefault: [];
    togglePublic: [];
    delete: [];
}>();
</script>

<template>
    <article
        class="premium-card collection-premium-card group rounded-2xl p-3.5 transition-[border-color,box-shadow,transform] duration-200 motion-safe:hover:-translate-y-0.5 sm:p-6"
    >
        <div
            class="flex flex-col gap-3 sm:gap-5 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
        >
            <!-- INFO -->

            <div class="flex min-w-0 items-start gap-3">
                <span
                    class="premium-pill collection-premium-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-xl shadow-sm transition-colors duration-200"
                    aria-hidden="true"
                >
                    <FolderUser
                        class="size-6 text-current"
                        aria-hidden="true"
                    />
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2
                            class="premium-heading min-w-0 text-xl font-bold wrap-anywhere"
                        >
                            {{ collection.name }}
                        </h2>
                        <span
                            v-if="collection.is_default"
                            class="premium-ideal rounded-full px-3 py-1 text-xs font-bold"
                        >
                            Predeterminada
                        </span>
                    </div>
                    <div
                        class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"
                    >
                        <p class="premium-metadata text-sm font-medium">
                            <PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            {{ collection.games_count }}
                            {{
                                collection.games_count === 1
                                    ? 'juego'
                                    : 'juegos'
                            }}
                        </p>
                        <p
                            class="inline-flex items-center gap-1.5 text-xs font-semibold"
                            :class="
                                collection.is_public
                                    ? 'text-emerald-700 dark:text-emerald-300'
                                    : 'text-zinc-500 dark:text-zinc-400'
                            "
                        >
                            <Globe2
                                v-if="collection.is_public"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <LockKeyhole
                                v-else
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{
                                collection.is_public ? 'Pública' : 'Privada'
                            }}</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- ACCIÓN PRINCIPAL + OPCIONES DE ADMINISTRACIÓN -->
            <div
                class="flex w-full items-center gap-2 @min-[38rem]/collections:w-auto @min-[38rem]/collections:shrink-0 @min-[38rem]/collections:justify-end"
            >
                <Link
                    :id="`collection-games-link-${collection.id}`"
                    :href="`/games?collection_id=${collection.id}`"
                    @click="emit('openGames', $event)"
                    :aria-label="`Ver juegos de ${collection.name}`"
                    class="premium-primary inline-flex min-h-11 flex-1 items-center justify-center rounded-xl px-5 py-2 text-sm font-bold @min-[38rem]/collections:flex-initial"
                >
                    Ver juegos
                </Link>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            :aria-label="`Opciones de ${collection.name}`"
                            :data-collection-menu="collection.id"
                            class="premium-outline inline-flex size-11 shrink-0 items-center justify-center rounded-xl"
                        >
                            <MoreHorizontal class="size-5" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-64">
                        <DropdownMenuItem
                            v-if="!collection.is_default"
                            @select="emit('makeDefault')"
                        >
                            <Star class="size-4" aria-hidden="true" />
                            Marcar como predeterminada
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :disabled="changingVisibility"
                            @select="emit('togglePublic')"
                        >
                            <LockKeyhole
                                v-if="collection.is_public"
                                class="size-4"
                                aria-hidden="true"
                            />
                            <Globe2 v-else class="size-4" aria-hidden="true" />
                            {{
                                collection.is_public
                                    ? 'Hacer privada'
                                    : 'Publicar colección'
                            }}
                        </DropdownMenuItem>
                        <template v-if="!collection.is_default">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                :disabled="syncInProgress"
                                @select="emit('delete')"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                                {{
                                    syncInProgress
                                        ? 'Eliminar (BGG en curso)'
                                        : 'Eliminar colección'
                                }}
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    </article>
</template>
