<script setup lang="ts">
defineProps<{
    loaded: boolean;
    showContinue: boolean;
    existingName: string | null;
    legacyName: string | null;
}>();

const emit = defineEmits<{
    continue: [];
}>();
</script>

<template>
    <div
        v-if="loaded"
        class="mt-5 rounded-2xl border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950/20"
    >
        <p class="font-black text-green-700 dark:text-green-300">
            ✓ Datos cargados desde BoardGameGeek
        </p>

        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
            Revisa ahora los datos y completa los campos propios de tu
            colección.
        </p>

        <button
            v-if="showContinue"
            type="button"
            class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
            @click="emit('continue')"
        >
            Continuar: revisar y guardar ↓
        </button>
    </div>

    <div
        v-if="existingName !== null"
        class="mt-5 rounded-2xl border border-orange-200 bg-orange-50 p-4 dark:border-orange-900 dark:bg-orange-950/20"
    >
        <p class="font-black text-orange-700 dark:text-orange-300">
            Este juego ya está importado desde BGG
        </p>

        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
            {{ existingName }} ya existe. Puedes añadirlo a otras colecciones
            conservando sus datos, su historial y las asociaciones que ya tiene.
            Si puedes editar la ficha, gestiona allí sus expansiones.
        </p>
    </div>

    <div
        v-if="legacyName !== null"
        role="status"
        class="mt-5 rounded-2xl border border-orange-200 bg-orange-50 p-4 dark:border-orange-900 dark:bg-orange-950/20"
    >
        <p class="font-black text-orange-700 dark:text-orange-300">
            ⚠ Ya tienes "{{ legacyName }}" en tu colección.
        </p>

        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
            Al guardar no se creará otro juego. Se vinculará tu juego actual con
            BoardGameGeek, conservando tus datos manuales y tu historial.
        </p>
    </div>
</template>
