<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import InterfacePalettePicker from '@/components/InterfacePalettePicker.vue';
import InputError from '@/components/InputError.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

type Palette = 'original' | 'calm-blue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Apariencia',
                href: edit(),
            },
        ],
    },
});

const page = usePage();

const currentPalette = computed<Palette>(() =>
    page.props.ui_palette === 'calm-blue' ? 'calm-blue' : 'original',
);

const form = useForm({
    ui_palette: currentPalette.value,
});

const save = () => {
    if (form.processing || form.ui_palette === currentPalette.value) return;

    form.patch('/settings/appearance', {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
        },
    });
};
</script>

<template>
    <Head title="Apariencia" />

    <div class="clover-premium min-w-0 space-y-6">
        <Heading
            variant="small"
            title="Apariencia"
            description="Personaliza la interfaz de Clover a tu gusto."
        />

        <section class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6">
            <div>
                <h2 class="premium-heading text-lg font-black">Interfaz</h2>

                <p class="premium-metadata mt-1 text-sm leading-6">
                    Compara los dos estilos y elige tu favorito. Tu elección se
                    guardará en tu cuenta.
                </p>
            </div>

            <form class="space-y-4" @submit.prevent="save">
                <InterfacePalettePicker
                    v-model="form.ui_palette"
                    :disabled="form.processing"
                />

                <InputError :message="form.errors.ui_palette" />

                <button
                    type="submit"
                    :disabled="
                        form.processing || form.ui_palette === currentPalette
                    "
                    class="premium-primary min-h-11 w-full rounded-xl px-4 py-3 text-sm font-bold disabled:opacity-50"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : form.ui_palette === currentPalette
                              ? 'Interfaz actual'
                              : 'Aplicar interfaz'
                    }}
                </button>

                <p
                    v-if="form.recentlySuccessful"
                    role="status"
                    class="text-sm font-semibold text-emerald-700 dark:text-emerald-400"
                >
                    Interfaz guardada correctamente.
                </p>
            </form>
        </section>

        <section class="premium-panel space-y-4 rounded-2xl p-4 sm:p-6">
            <div>
                <h2 class="premium-heading text-lg font-black">
                    Modo de pantalla
                </h2>

                <p class="premium-metadata mt-1 text-sm leading-6">
                    Elige entre claro, oscuro o la configuración de tu
                    dispositivo.
                </p>
            </div>

            <AppearanceTabs />
        </section>
    </div>
</template>
