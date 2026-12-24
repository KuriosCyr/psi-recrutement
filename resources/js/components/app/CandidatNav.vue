<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ current: 'tableau' | 'profil' | 'donnees' }>();
const tabs = [
    { key: 'tableau', label: 'Mes candidatures', href: '/candidat' },
    { key: 'profil', label: 'Mon profil', href: '/candidat/profil' },
    { key: 'donnees', label: 'Mes données', href: '/candidat/donnees' },
];
</script>

<template>
    <nav
        class="flex gap-7 overflow-x-auto border-b border-border"
        aria-label="Espace candidat"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="-mb-px border-b-2 py-3 text-[15px] font-semibold whitespace-nowrap transition-colors duration-200 hover:border-[var(--psi-accent)] hover:text-foreground"
            :class="
                tab.key === current
                    ? 'border-foreground text-foreground'
                    : 'border-transparent text-neutral-600'
            "
            :aria-current="tab.key === current ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
