<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import {
    Bookmark,
    Check,
    Clock,
    ExternalLink,
    Gamepad2,
    Plus,
    Star,
    Users,
} from '@lucide/vue';

import type { DiscoveryGame } from '@/types/discovery';

const props = defineProps<{ game: DiscoveryGame; players: number }>();
const page = usePage();
const form = useForm({
    priority: props.game.priority ?? 2,
    target_price:
        props.game.target_price === null ? '' : String(props.game.target_price),
    notes: props.game.notes ?? '',
});
const editing = ref(false);
const imageFailed = ref(false);
const saved = computed(() => props.game.priority !== null);
const owned = computed(() => Number(props.game.owned) === 1);
const url = computed(
    () => 'https://boardgamegeek.com/boardgame/' + props.game.bgg_id,
);
const votes = computed(() => {
    const best = Number(props.game.best_votes ?? 0);
    const recommended = Number(props.game.recommended_votes ?? 0);
    const notRecommended = Number(props.game.not_recommended_votes ?? 0);
    const total = best + recommended + notRecommended;
    return { best, recommended, notRecommended, total };
});
const ideal = computed(
    () =>
        votes.value.best > votes.value.recommended &&
        votes.value.best > votes.value.notRecommended,
);
const recommended = computed(
    () =>
        votes.value.best + votes.value.recommended > votes.value.notRecommended,
);
const fit = computed(() => {
    if (!props.players || !votes.value.total) return '';
    if (votes.value.total < 20) return 'Pocos votos';
    if (ideal.value) return `Óptimo a ${props.players}`;
    if (recommended.value) return `Recomendado a ${props.players}`;
    return `No recomendado a ${props.players}`;
});

watch(
    () => props.game.thumbnail_url,
    () => {
        imageFailed.value = false;
    },
);
watch(
    () => props.game.priority,
    (priority) => {
        if (priority === null) {
            form.defaults({ priority: 2, target_price: '', notes: '' });
            form.reset();
            editing.value = false;
        }
    },
);

const save = () => {
    form.transform((data) => ({ ...data, return_to: page.url })).put(
        `/discover/purchases/${props.game.bgg_id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editing.value = false;
            },
        },
    );
};

const remove = () => {
    form.transform((data) => ({ ...data, return_to: page.url })).delete(
        `/discover/purchases/${props.game.bgg_id}`,
        {
            preserveScroll: true,
        },
    );
};

const range = (min: number | null, max: number | null) => {
    if (min === null && max === null) return '—';
    if (min === null) return '≤' + max;
    if (max === null) return '≥' + min;
    return min === max ? String(min) : `${min}–${max}`;
};

const percent = (count: number) =>
    votes.value.total ? Math.round((count / votes.value.total) * 100) : 0;
</script>

<template>
    <article
        class="overflow-hidden rounded-2xl border border-border bg-card shadow-sm"
    >
        <div class="flex items-start gap-3 p-4">
            <a
                :href="url"
                target="_blank"
                rel="noopener noreferrer"
                class="relative flex aspect-[4/5] w-[84px] shrink-0 items-center justify-center overflow-hidden rounded-xl bg-muted sm:w-24"
                :aria-label="'Ver ' + game.name + ' en BGG'"
            >
                <img
                    v-if="game.thumbnail_url && !imageFailed"
                    :src="game.thumbnail_url"
                    alt=""
                    class="h-full w-full object-contain"
                    loading="lazy"
                    decoding="async"
                    referrerpolicy="no-referrer"
                    @error="imageFailed = true"
                />
                <Gamepad2
                    v-else
                    class="size-8 text-muted-foreground"
                    aria-hidden="true"
                />
            </a>
            <div class="min-w-0 flex-1">
                <h2 class="leading-tight font-bold">{{ game.name }}</h2>
                <div
                    class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                >
                    <span
                        v-if="game.rating !== null"
                        class="inline-flex items-center gap-1 font-bold text-foreground"
                        ><Star class="size-3.5 text-brand" />{{
                            Number(game.rating).toFixed(1)
                        }}</span
                    >
                    <span v-if="game.rank !== null">BGG #{{ game.rank }}</span>
                    <span v-if="game.year">{{ game.year }}</span>
                </div>
                <div
                    class="mt-3 flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1"
                        ><Users class="size-4" />{{
                            range(game.min_players, game.max_players)
                        }}</span
                    >
                    <span class="inline-flex items-center gap-1"
                        ><Clock class="size-4" />{{
                            range(game.min_playtime, game.max_playtime)
                        }}
                        min</span
                    >
                    <span v-if="game.complexity !== null"
                        >{{ Number(game.complexity).toFixed(1) }}/5</span
                    >
                </div>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <span
                        v-if="fit"
                        class="rounded-full px-2.5 py-1 text-xs font-semibold"
                        :class="
                            votes.total < 20
                                ? 'bg-muted text-muted-foreground'
                                : ideal
                                  ? 'bg-brand/10 text-brand dark:text-highlight'
                                  : recommended
                                    ? 'bg-muted text-foreground'
                                    : 'bg-muted text-muted-foreground'
                        "
                        >{{ fit }}</span
                    >
                    <span
                        v-if="owned"
                        class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold"
                        ><Check class="size-3" /> En mi colección</span
                    >
                    <span
                        v-if="Number(game.shared) === 1 && !owned"
                        class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold"
                        >En colección de amigos</span
                    >
                    <span
                        v-if="saved"
                        class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold"
                        >Guardado</span
                    >
                    <span
                        v-if="!game.details_at"
                        class="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground"
                        >Pendiente de BGG</span
                    >
                </div>
            </div>
            <button
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-border text-brand hover:bg-brand/10 dark:text-highlight"
                :aria-label="
                    saved
                        ? 'Editar futura compra de ' + game.name
                        : 'Guardar ' + game.name + ' en futuras compras'
                "
                :aria-expanded="saved ? editing : undefined"
                :disabled="form.processing"
                @click="saved ? (editing = !editing) : save()"
            >
                <Bookmark
                    class="size-5"
                    :fill="saved ? 'currentColor' : 'none'"
                />
            </button>
        </div>

        <div
            v-if="saved && (game.notes || game.target_price !== null)"
            class="space-y-1 px-4 pb-4 text-sm"
        >
            <p v-if="game.target_price !== null" class="font-semibold">
                Precio objetivo:
                {{
                    Number(game.target_price).toLocaleString('es-ES', {
                        style: 'currency',
                        currency: 'EUR',
                    })
                }}
            </p>
            <p
                v-if="game.notes"
                class="break-words whitespace-pre-wrap text-muted-foreground"
            >
                {{ game.notes }}
            </p>
        </div>
        <div v-if="players && votes.total" class="space-y-2 px-4 pb-4">
            <div
                class="flex items-center justify-between text-xs text-muted-foreground"
            >
                <span>Opiniones a {{ players }} jugadores</span
                ><span>{{ votes.total.toLocaleString('es-ES') }} votos</span>
            </div>
            <div
                class="flex h-2 overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
            >
                <div
                    class="bg-emerald-500"
                    :style="{ width: (votes.best / votes.total) * 100 + '%' }"
                />
                <div
                    class="bg-amber-400"
                    :style="{
                        width: (votes.recommended / votes.total) * 100 + '%',
                    }"
                />
                <div
                    class="bg-rose-500"
                    :style="{
                        width: (votes.notRecommended / votes.total) * 100 + '%',
                    }"
                />
            </div>
            <div
                class="flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-muted-foreground"
            >
                <span>Óptimo {{ percent(votes.best) }} %</span>
                <span>Recomendado {{ percent(votes.recommended) }} %</span>
                <span
                    >No recomendado {{ percent(votes.notRecommended) }} %</span
                >
            </div>
        </div>

        <details
            v-if="game.categories || game.mechanisms"
            class="border-t border-border px-4 py-2 text-xs"
        >
            <summary class="cursor-pointer font-medium text-muted-foreground">
                Categorías y mecánicas
            </summary>
            <p v-if="game.categories" class="mt-2">{{ game.categories }}</p>
            <p v-if="game.mechanisms" class="mt-1 text-muted-foreground">
                {{ game.mechanisms }}
            </p>
        </details>

        <div
            class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm"
        >
            <a
                :href="url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-semibold text-muted-foreground hover:text-foreground"
                >BGG <ExternalLink class="size-3.5"
            /></a>
            <Link
                v-if="!owned && game.details_at"
                :href="'/games/create?discovery_bgg_id=' + game.bgg_id"
                class="inline-flex items-center gap-1 rounded-lg bg-brand/10 px-3 py-2 text-xs font-semibold text-brand dark:text-highlight"
                ><Plus class="size-4" /> Añadir a colección</Link
            >
        </div>

        <form
            v-if="editing"
            class="space-y-3 border-t border-border bg-muted/30 p-4"
            @submit.prevent="save"
        >
            <label class="block text-xs font-semibold"
                >Prioridad
                <select
                    v-model.number="form.priority"
                    class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                >
                    <option :value="1">Alta</option>
                    <option :value="2">Normal</option>
                    <option :value="3">Baja</option>
                </select>
            </label>
            <label class="block text-xs font-semibold"
                >Precio objetivo (€)
                <input
                    v-model="form.target_price"
                    type="number"
                    min="0"
                    max="999999.99"
                    step="0.01"
                    class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                />
            </label>
            <label class="block text-xs font-semibold"
                >Notas personales
                <textarea
                    v-model="form.notes"
                    maxlength="2000"
                    rows="2"
                    class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                />
            </label>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button
                    type="button"
                    :disabled="form.processing"
                    class="text-sm font-semibold text-destructive"
                    @click="remove"
                >
                    Quitar de futuras compras
                </button>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-brand px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                >
                    Guardar
                </button>
            </div>
        </form>
        <div
            v-if="form.hasErrors"
            role="alert"
            class="px-4 pb-3 text-xs text-destructive"
        >
            {{ Object.values(form.errors).join(' ') }}
        </div>
    </article>
</template>
