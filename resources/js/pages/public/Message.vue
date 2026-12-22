<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ title: string; message: string }>();
</script>

<template>
    <PublicLayout :title="title">
        <div class="mx-auto max-w-md space-y-3 text-center">
            <h1 class="text-xl font-semibold">{{ title }}</h1>
            <p class="text-sm text-neutral-700">{{ message }}</p>
            <Link href="/" class="btn-primaire">Voir les avis</Link>
        </div>
    </PublicLayout>
</template>
