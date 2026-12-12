<script setup lang="ts">
import { ArrowDown, Check } from '@lucide/vue';

defineProps<{
    visible: boolean;
    selected: number;
    required: number;
    complete: boolean;
    hint: string;
}>();

defineEmits<{ review: [] }>();
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            enter-from-class="translate-y-4 opacity-0"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="translate-y-4 opacity-0"
        >
            <div
                v-if="visible"
                class="fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-40 mx-auto flex max-w-md items-center gap-3 rounded-2xl bg-zinc-900 p-2.5 pl-4 text-white shadow-2xl ring-1 ring-white/10 dark:bg-zinc-800"
            >
                <div class="min-w-0 flex-1">
                    <div
                        class="flex items-center gap-1.5"
                        :aria-label="`Has elegido ${selected} de ${required}`"
                    >
                        <span
                            v-for="index in required"
                            :key="index"
                            class="flex size-5 items-center justify-center rounded-full text-[10px] font-black transition-colors"
                            :class="
                                index <= selected
                                    ? 'bg-highlight text-black'
                                    : 'bg-white/15 text-white/70'
                            "
                            aria-hidden="true"
                        >
                            <Check v-if="index <= selected" class="size-3" />
                            <template v-else>{{ index }}</template>
                        </span>
                        <span class="ml-1 text-xs font-semibold text-white/70">
                            {{ selected }}/{{ required }}
                        </span>
                    </div>
                    <p class="mt-0.5 truncate text-sm font-bold">
                        {{ hint }}
                    </p>
                </div>

                <button
                    type="button"
                    class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-xl px-4 text-sm font-black transition focus-visible:ring-2 focus-visible:ring-highlight focus-visible:outline-none"
                    :class="
                        complete
                            ? 'bg-highlight text-black hover:brightness-95'
                            : 'bg-white/10 text-white hover:bg-white/20'
                    "
                    @click="$emit('review')"
                >
                    <!-- Solo baja al resumen: el voto se guarda con «Confirmar votos». -->
                    {{ complete ? 'Revisar y confirmar' : 'Revisar' }}
                    <ArrowDown class="size-4" />
                </button>
            </div>
        </Transition>
    </Teleport>
</template>
