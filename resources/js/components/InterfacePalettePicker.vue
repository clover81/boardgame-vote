<script setup lang="ts">
import { ref } from 'vue';
import {
    CheckCircle2,
    Circle,
    Dices,
    UsersRound,
    LibraryBig,
    Sun,
    Moon,
} from '@lucide/vue';

type Palette = 'original' | 'calm-blue';

const model = defineModel<Palette>({ required: true });

defineProps<{
    disabled?: boolean;
}>();

const previewMode = ref<'light' | 'dark'>('light');

const palettes = [
    {
        id: 'original',
        name: 'Clover Signature',
        description: 'Violeta mineral y lima suave',
        primary: '#5945b6',
        primaryDark: '#6651c1',
        accent: '#d8e69b',
        brand: '#34264f',
        light: '#fbfafd',
        dark: '#14121b',
        soft: '#eeeaf8',
        softDark: '#342b45',
        ink: '#211d2b',
    },
    {
        id: 'calm-blue',
        name: 'Calm Blue',
        description: 'Verde azulado y albaricoque',
        primary: '#14656b',
        primaryDark: '#14656b',
        accent: '#ffdb9c',
        brand: '#10464d',
        light: '#f6faf9',
        dark: '#192b2e',
        soft: '#e8f4f1',
        softDark: '#233d40',
        ink: '#10464d',
    },
] as const;
</script>

<template>
    <div class="min-w-0 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-bold">Elige tu interfaz</p>

            <div
                role="group"
                aria-label="Modo de la vista previa"
                class="inline-flex gap-1 rounded-xl border border-border p-1"
            >
                <button
                    type="button"
                    :aria-pressed="previewMode === 'light'"
                    :class="
                        previewMode === 'light'
                            ? 'bg-muted font-bold'
                            : 'text-muted-foreground'
                    "
                    class="flex min-h-9 items-center gap-1 rounded-lg px-2 text-xs"
                    @click="previewMode = 'light'"
                >
                    <Sun class="size-4" aria-hidden="true" />
                    Claro
                </button>

                <button
                    type="button"
                    :aria-pressed="previewMode === 'dark'"
                    :class="
                        previewMode === 'dark'
                            ? 'bg-muted font-bold'
                            : 'text-muted-foreground'
                    "
                    class="flex min-h-9 items-center gap-1 rounded-lg px-2 text-xs"
                    @click="previewMode = 'dark'"
                >
                    <Moon class="size-4" aria-hidden="true" />
                    Oscuro
                </button>
            </div>
        </div>

        <div
            role="group"
            aria-label="Paleta de la interfaz"
            class="grid min-w-0 grid-cols-2 gap-2 sm:gap-3"
        >
            <button
                v-for="palette in palettes"
                :key="palette.id"
                type="button"
                :aria-pressed="model === palette.id"
                :disabled="disabled"
                :style="{
                    borderColor:
                        model === palette.id
                            ? previewMode === 'dark'
                                ? palette.primaryDark
                                : palette.primary
                            : undefined,
                }"
                class="min-w-0 rounded-2xl border-2 border-border p-2 text-left transition-colors hover:border-current focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-60 sm:p-3"
                @click="model = palette.id"
            >
                <div
                    aria-hidden="true"
                    class="space-y-2 overflow-hidden rounded-xl border border-black/10 p-2"
                    :style="{
                        background:
                            previewMode === 'dark'
                                ? palette.dark
                                : palette.light,
                        color: previewMode === 'dark' ? '#ffffff' : palette.ink,
                    }"
                >
                    <div
                        class="flex items-center gap-1.5 rounded-lg p-2 text-white"
                        :style="{ background: palette.brand }"
                    >
                        <Dices
                            class="size-5 shrink-0"
                            :style="{ color: palette.accent }"
                        />

                        <span class="truncate text-xs font-black">
                            Clover
                        </span>
                    </div>

                    <div
                        class="flex items-center gap-1 text-[11px] font-black sm:text-xs"
                    >
                        <LibraryBig class="size-4 shrink-0" />
                        Mi colección
                    </div>

                    <div
                        class="rounded-md px-1 py-2 text-center text-[10px] font-bold text-white sm:text-xs"
                        :style="{
                            background:
                                previewMode === 'dark'
                                    ? palette.primaryDark
                                    : palette.primary,
                        }"
                    >
                        Nueva votación
                    </div>

                    <div
                        v-for="(Icon, index) in [Dices, UsersRound]"
                        :key="index"
                        class="flex min-w-0 items-center gap-1.5 rounded-lg p-2"
                        :style="{
                            background:
                                previewMode === 'dark'
                                    ? palette.softDark
                                    : palette.soft,
                        }"
                    >
                        <div
                            class="flex size-7 shrink-0 items-center justify-center rounded-md"
                            :style="{
                                background: palette.brand,
                                color: palette.accent,
                            }"
                        >
                            <component :is="Icon" class="size-4" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div
                                class="h-1.5 w-4/5 rounded-full"
                                :style="{
                                    background:
                                        previewMode === 'dark'
                                            ? '#ffffffb0'
                                            : palette.ink,
                                }"
                            />

                            <div
                                class="h-1 w-3/5 rounded-full bg-gray-400/60"
                            />
                        </div>
                    </div>

                    <div class="flex gap-1 pt-1">
                        <span
                            v-for="color in [
                                previewMode === 'dark'
                                    ? palette.primaryDark
                                    : palette.primary,
                                palette.accent,
                                palette.soft,
                            ]"
                            :key="color"
                            class="size-4 rounded-full border border-black/10"
                            :style="{ background: color }"
                        />
                    </div>
                </div>

                <div class="mt-3 flex items-start justify-between gap-1">
                    <span class="text-xs font-black wrap-anywhere sm:text-sm">
                        {{ palette.name }}
                    </span>

                    <CheckCircle2
                        v-if="model === palette.id"
                        class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                        aria-hidden="true"
                    />

                    <Circle
                        v-else
                        class="size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                </div>

                <p
                    class="mt-1 text-[11px] leading-4 text-muted-foreground sm:text-xs"
                >
                    {{ palette.description }}
                </p>
            </button>
        </div>
    </div>
</template>
