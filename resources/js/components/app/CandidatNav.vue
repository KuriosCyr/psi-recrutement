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
        class="flex gap-1 overflow-x-auto border-b"
        aria-label="Espace candidat"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="border-b-2 px-3 py-2 text-sm whitespace-nowrap"
            :class="
                tab.key === current
                    ? 'border-[var(--psi-primaire)] font-semibold text-[var(--psi-primaire)]'
                    : 'border-transparent text-neutral-600'
            "
            :aria-current="tab.key === current ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
