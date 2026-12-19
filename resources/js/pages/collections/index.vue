<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { LibraryBig } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';

import { Head, router, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import BggSyncPanel from '@/components/collections/BggSyncPanel.vue';
import CollectionCard from '@/components/collections/CollectionCard.vue';
import DeleteCollectionDialog from '@/components/collections/DeleteCollectionDialog.vue';
import FriendCollectionCard from '@/components/collections/FriendCollectionCard.vue';
import NewCollectionForm from '@/components/collections/NewCollectionForm.vue';
import ShareCatalogSection from '@/components/collections/ShareCatalogSection.vue';
import { collectionSyncInProgress } from '@/lib/bgg-sync';
import { focusWasLost } from '@/lib/focus';
import type { Collection, FriendCollection } from '@/types/collections';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

const props = defineProps<{
    collections: Collection[];
    friendCollections: FriendCollection[];
    publicCatalogPath: string | null;
}>();

const collectionReturnKey = `collection-card-return:${usePage().props.auth.user?.id}`;
const rememberCollection = (event: MouseEvent, collectionId: number) =>
    rememberListCard(collectionReturnKey, 'collections', event, collectionId);
const restoreCollection = () =>
    restoreListCard(
        collectionReturnKey,
        'collections',
        'collection-games-link-',
    );

/*
|--------------------------------------------------------------------------
| Predeterminada
|--------------------------------------------------------------------------
*/

const makeDefault = (collection: Collection) => {
    if (collection.is_default) {
        return;
    }

    router.patch(
        `/collections/${collection.id}/default`,
        {},
        {
            preserveScroll: true,
            // La predeterminada pasa a encabezar la lista: al mover su tarjeta
            // el navegador quita el foco del menú. Devolverlo a ese menú.
            onFinish: async () => {
                await nextTick();
                if (focusWasLost()) collectionMenu(collection.id)?.focus();
            },
        },
    );
};

const changingVisibility = ref(false);

const togglePublic = (collection: Collection) => {
    if (changingVisibility.value) return;

    router.patch(
        `/collections/${collection.id}/public`,
        { is_public: !collection.is_public },
        {
            preserveScroll: true,
            onStart: () => {
                changingVisibility.value = true;
            },
            onFinish: () => {
                changingVisibility.value = false;
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Eliminar
|--------------------------------------------------------------------------
*/

const collectionToDelete = ref<Collection | null>(null);
const deleteCollectionDialogOpen = ref(false);
const deletingCollection = ref(false);
const deleteCollectionError = ref('');

const selectedCollectionSyncInProgress = computed(() =>
    props.collections.some(
        (collection) =>
            collection.id === collectionToDelete.value?.id &&
            collectionSyncInProgress(collection),
    ),
);

// Al cerrar el diálogo, volver al menú de la tarjeta (o al de la tarjeta
// vecina si la colección se ha eliminado), no al principio de la página.
let deleteFocusId: number | undefined;
let deleteFocusFallbackId: number | undefined;

const collectionMenu = (id: number | undefined) =>
    id === undefined
        ? null
        : document.querySelector<HTMLElement>(`[data-collection-menu="${id}"]`);

const restoreDeleteFocus = (event: Event) => {
    const target =
        collectionMenu(deleteFocusId) ?? collectionMenu(deleteFocusFallbackId);

    if (target) {
        event.preventDefault();
        target.focus();
    }

    deleteFocusId = undefined;
    deleteFocusFallbackId = undefined;
};

const deleteCollection = (collection: Collection) => {
    // La comprobación de sincronización es la de esta colección: la anterior
    // pudo empezar a sincronizarse con su diálogo abierto y no debe bloquear.
    if (
        collection.is_default ||
        deletingCollection.value ||
        collectionSyncInProgress(collection)
    ) {
        return;
    }

    deleteCollectionError.value = '';
    const ids = props.collections.map((item) => item.id);
    const index = ids.indexOf(collection.id);
    deleteFocusId = collection.id;
    deleteFocusFallbackId = ids[index + 1] ?? ids[index - 1];
    collectionToDelete.value = collection;
    deleteCollectionDialogOpen.value = true;
};

const confirmDeleteCollection = () => {
    const collection = collectionToDelete.value;

    if (!collection || collection.is_default || deletingCollection.value) {
        return;
    }

    router.delete(`/collections/${collection.id}`, {
        preserveScroll: true,

        onStart: () => {
            deletingCollection.value = true;
        },

        onSuccess: () => {
            deleteCollectionDialogOpen.value = false;
            collectionToDelete.value = null;
        },

        onError: (errors) => {
            deleteCollectionError.value =
                errors.collection ?? 'No se ha podido eliminar la colección.';
        },

        onFinish: () => {
            deletingCollection.value = false;
        },
    });
};
</script>

<template>
    <Head title="Colecciones" />

    <AppLayout>
        <div
            class="clover-premium collections-premium @container/collections mx-auto w-full max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <!-- ================================================== -->
            <!-- CABECERA                                           -->
            <!-- ================================================== -->

            <PhotoHero
                title="Mis colecciones"
                subtitle="Organiza tus juegos en colecciones."
                kicker="Ludoteca · Clover"
                :icon="LibraryBig"
            />

            <NewCollectionForm />

            <!-- ================================================== -->
            <!-- ERROR GENERAL                                      -->
            <!-- ================================================== -->

            <div
                v-if="$page.props.errors.collection"
                class="mt-6 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300"
            >
                {{ $page.props.errors.collection }}
            </div>

            <!-- ================================================== -->
            <!-- LISTADO                                            -->
            <!-- ================================================== -->

            <div
                v-if="collections.length"
                class="mt-4 space-y-3 sm:mt-6 sm:space-y-4"
            >
                <CollectionCard
                    v-for="collection in collections"
                    :key="collection.id"
                    :collection="collection"
                    :changing-visibility="changingVisibility"
                    :sync-in-progress="collectionSyncInProgress(collection)"
                    @open-games="rememberCollection($event, collection.id)"
                    @make-default="makeDefault(collection)"
                    @toggle-public="togglePublic(collection)"
                    @delete="deleteCollection(collection)"
                />
            </div>

            <!-- SIN COLECCIONES -->

            <div
                v-else
                class="mt-8 rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    No tienes colecciones
                </p>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    Crea la primera para empezar a organizar tus juegos.
                </p>
            </div>
            <!-- Colecciones de otros usuarios: SOLO LECTURA. -->
            <section
                id="friend-collections"
                v-if="friendCollections.length"
                class="mt-10 scroll-mt-24"
            >
                <h2
                    class="premium-heading mb-4 text-2xl font-black tracking-tight"
                >
                    De otros usuarios
                </h2>

                <div class="space-y-4">
                    <FriendCollectionCard
                        v-for="friendCollection in friendCollections"
                        :key="friendCollection.id"
                        :collection="friendCollection"
                        @open-games="
                            rememberCollection($event, friendCollection.id)
                        "
                    />
                </div>
            </section>

            <!-- COMPARTIR CATÁLOGO -->
            <ShareCatalogSection
                v-if="publicCatalogPath"
                :path="publicCatalogPath"
            />

            <!-- SINCRONIZACIÓN BGG -->
            <BggSyncPanel :collections="collections" />
        </div>
        <DeleteCollectionDialog
            v-model:open="deleteCollectionDialogOpen"
            :name="collectionToDelete?.name"
            :sync-in-progress="selectedCollectionSyncInProgress"
            :error="deleteCollectionError"
            :deleting="deletingCollection"
            @confirm="confirmDeleteCollection"
            @close-auto-focus="restoreDeleteFocus"
        />
        <ScrollToTopProgress
            :remember-position="false"
            @position-restored="restoreCollection"
            compact-on-mobile
        />
    </AppLayout>
</template>
