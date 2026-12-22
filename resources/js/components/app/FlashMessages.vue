<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const flash = computed(
    () => (usePage().props.flash ?? {}) as { success?: string; error?: string },
);
</script>

<template>
    <div
        v-if="flash.success"
        role="status"
        class="rounded-md border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900"
    >
        {{ flash.success }}
    </div>
    <div
        v-if="flash.error"
        role="alert"
        class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900"
    >
        {{ flash.error }}
    </div>
</template>
