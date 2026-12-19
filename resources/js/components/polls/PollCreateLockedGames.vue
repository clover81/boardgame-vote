<script setup lang="ts">
defineProps<{
    processing: boolean;
}>();
</script>

<template>
    <!-- Paso 3 aún bloqueado: así la numeración no salta del 2 al 4. -->
    <section
        :inert="processing"
        class="premium-panel box-border w-full min-w-0 rounded-2xl p-4 opacity-70 sm:p-6"
        aria-disabled="true"
    >
        <div class="flex items-center gap-3">
            <div
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-zinc-100 font-black text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
            >
                3
            </div>

            <div>
                <p class="font-bold text-zinc-900 dark:text-zinc-100">
                    Elige los juegos
                </p>

                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    Selecciona al menos 2 jugadores para ver los juegos que
                    encajan.
                </p>
            </div>
        </div>
    </section>
</template>
