<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Page from '@/components/app/Page.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

defineProps<{ postings: any[] }>();
</script>

<template>
    <Page
        title="Mes évaluations"
        subtitle="Les avis pour lesquels vous siégez au comité de recrutement."
    >
        <ul class="grid gap-3 md:grid-cols-2">
            <li v-for="p in postings" :key="p.id" class="carte space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="font-semibold">{{ p.title }}</h2>
                        <p class="text-xs text-muted-foreground">
                            {{ p.reference }} · vous êtes
                            {{ p.role_label.toLowerCase() }}
                        </p>
                    </div>
                    <StatutBadge :value="p.status" :label="p.status_label" />
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        :href="`/interne/avis/${p.id}/evaluation`"
                        class="btn-primaire btn-petit"
                        >{{
                            p.open
                                ? 'Évaluer les dossiers'
                                : 'Voir mes évaluations'
                        }}</Link
                    >
                    <Link
                        v-if="p.tests_open"
                        :href="`/interne/avis/${p.id}/entretiens`"
                        class="btn-secondaire btn-petit"
                        >Grilles d'entretien</Link
                    >
                </div>
            </li>
        </ul>
        <p v-if="!postings.length" class="text-sm text-muted-foreground">
            Vous ne siégez à aucun comité pour le moment.
        </p>
    </Page>
</template>
