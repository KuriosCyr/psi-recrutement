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
            class="-mt-1 flex gap-1 overflow-x-auto border-b"
            aria-label="Sections de l'avis"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="base + tab.path"
                class="border-b-2 px-3 py-2 text-sm whitespace-nowrap"
                :class="
                    tab.key === current
                        ? 'border-primary font-semibold text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="tab.key === current ? 'page' : undefined"
            >
                {{ tab.label }}
            </Link>
        </nav>
        <slot />
    </Page>
</template>
