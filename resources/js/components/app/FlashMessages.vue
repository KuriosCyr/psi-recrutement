<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from 'lucide-vue-next';
import { computed } from 'vue';

const flash = computed(
    () => (usePage().props.flash ?? {}) as { success?: string; error?: string },
);
</script>

<template>
    <div
        v-if="flash.success"
        role="status"
        class="apparition flex items-start gap-3 rounded-xl border border-lime-300 bg-lime-50 px-4 py-3 text-sm text-lime-950 dark:border-lime-500/30 dark:bg-lime-500/10 dark:text-lime-100"
    >
        <CircleCheck class="mt-px size-5 shrink-0" aria-hidden="true" />
        <span>{{ flash.success }}</span>
    </div>
    <div
        v-if="flash.error"
        role="alert"
        class="apparition flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-950 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100"
    >
        <CircleAlert class="mt-px size-5 shrink-0" aria-hidden="true" />
        <span>{{ flash.error }}</span>
    </div>
</template>
