<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import FlashMessages from '@/components/app/FlashMessages.vue';
import AppLayout from '@/layouts/AppLayout.vue';

/** Gabarit commun des écrans internes : fil d'Ariane, titre, messages, actions. */
defineProps<{
    title: string;
    /** Titre affiché, s'il diffère du titre de l'onglet. */
    heading?: string;
    subtitle?: string;
    breadcrumbs?: { title: string; href: string }[];
}>();
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="breadcrumbs ?? [{ title, href: '#' }]">
        <div
            class="apparition mx-auto flex w-full max-w-[1400px] flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
        >
            <FlashMessages />
            <header
                class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3"
            >
                <div class="min-w-0 space-y-1.5">
                    <h1
                        class="text-2xl leading-tight font-semibold text-balance sm:text-3xl"
                    >
                        {{ heading ?? title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="max-w-3xl text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ subtitle }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <slot name="actions" />
                </div>
            </header>
            <slot />
        </div>
    </AppLayout>
</template>
