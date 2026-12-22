<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import FlashMessages from '@/components/app/FlashMessages.vue';
import AppLayout from '@/layouts/AppLayout.vue';

/** Gabarit commun des écrans internes : fil d'Ariane, titre, messages, actions. */
defineProps<{
    title: string;
    subtitle?: string;
    breadcrumbs?: { title: string; href: string }[];
}>();
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="breadcrumbs ?? [{ title, href: '#' }]">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <FlashMessages />
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">{{ title }}</h1>
                    <p v-if="subtitle" class="text-sm text-muted-foreground">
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
