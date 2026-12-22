<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
}>();
</script>

<template>
    <nav
        v-if="links.length > 3"
        class="flex flex-wrap gap-1"
        aria-label="Pagination"
    >
        <template v-for="(link, i) in links" :key="i">
            <span
                v-if="!link.url"
                class="rounded border px-3 py-1.5 text-sm text-muted-foreground"
                v-html="link.label"
            />
            <Link
                v-else
                :href="link.url"
                preserve-scroll
                class="rounded border px-3 py-1.5 text-sm"
                :class="
                    link.active
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-accent'
                "
                :aria-current="link.active ? 'page' : undefined"
                ><span v-html="link.label"
            /></Link>
        </template>
    </nav>
</template>
