<script setup lang="ts">
import { MessageSquare } from '@lucide/vue';
import { playerNameColor } from '@/lib/player-colors';
import type { MeetupInvitation } from '@/types/meetups';

defineProps<{ comments: MeetupInvitation[] }>();
</script>

<template>
    <section class="premium-panel mt-5 rounded-2xl p-4 sm:p-6">
        <h2 class="premium-heading flex items-center gap-2 text-lg font-black">
            <MessageSquare class="size-5" aria-hidden="true" />
            Comentarios privados
        </h2>

        <p v-if="!comments.length" class="premium-metadata mt-3 text-sm">
            Todavía no hay comentarios.
        </p>

        <div v-else class="mt-3 space-y-3">
            <article
                v-for="guest in comments"
                :key="guest.id"
                class="premium-pill rounded-xl p-3"
            >
                <p
                    :class="[
                        'font-bold',
                        playerNameColor(guest.display_name, guest.color),
                    ]"
                >
                    {{ guest.display_name }}
                </p>
                <p
                    class="mt-1 text-sm leading-6 wrap-anywhere whitespace-pre-line"
                >
                    {{ guest.comment }}
                </p>
            </article>
        </div>
    </section>
</template>
