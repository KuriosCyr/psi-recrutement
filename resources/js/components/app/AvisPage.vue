<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Page from '@/components/app/Page.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

/** Gabarit des écrans RH d'un avis : titre, étape et onglets de navigation. */
const props = defineProps<{
    posting: {
        id: number;
        reference: string;
        title: string;
        status: string;
        status_label: string;
    };
    current: string;
    title?: string;
}>();

const tabs = [
    { key: 'fiche', label: 'Fiche', path: '' },
    { key: 'dossiers', label: 'Dossiers', path: '/dossiers' },
    { key: 'comite', label: 'Comité et grille', path: '/comite' },
    { key: 'preselection', label: 'Présélection', path: '/preselection' },
    { key: 'epreuves', label: 'Épreuves', path: '/epreuves' },
    { key: 'synthese', label: 'Synthèse et décision', path: '/synthese' },
    { key: 'rapports', label: 'Rapport final', path: '/rapports' },
];
const base = `/interne/avis/${props.posting.id}`;
</script>

<template>
    <Page
        :title="title ? `${title} — ${posting.title}` : posting.title"
        :breadcrumbs="[
            { title: 'Avis de recrutement', href: '/interne/avis' },
            { title: posting.reference, href: base },
        ]"
    >
        <template #actions>
            <StatutBadge
                :value="posting.status"
                :label="posting.status_label"
            />
            <slot name="actions" />
        </template>
        <nav
            class="-mt-2 flex gap-6 overflow-x-auto border-b border-border"
            aria-label="Sections de l'avis"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="base + tab.path"
                class="-mb-px border-b-2 py-3 text-sm font-semibold whitespace-nowrap transition-colors duration-200"
                :class="
                    tab.key === current
                        ? 'border-foreground text-foreground'
                        : 'border-transparent text-muted-foreground hover:border-[var(--psi-accent)] hover:text-foreground'
                "
                :aria-current="tab.key === current ? 'page' : undefined"
            >
                {{ tab.label }}
            </Link>
        </nav>
        <slot />
    </Page>
</template>
