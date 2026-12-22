<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Page from '@/components/app/Page.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

defineProps<{
    requests: any;
    statuses: { value: string; label: string }[];
    filter: string | null;
    canCreate: boolean;
}>();
const filterBy = (e: Event) =>
    router.get(
        '/interne/demandes',
        { statut: (e.target as HTMLSelectElement).value || undefined },
        { preserveState: true },
    );
</script>

<template>
    <Page
        title="Demandes de recrutement"
        subtitle="Besoins exprimés par les managers, à valider par le DRH."
    >
        <template #actions>
            <Link
                v-if="canCreate"
                href="/interne/demandes/create"
                class="btn-primaire"
                >Nouvelle demande</Link
            >
        </template>
        <div class="max-w-xs">
            <label for="statut" class="sr-only">Filtrer par statut</label>
            <select
                id="statut"
                class="champ"
                :value="filter ?? ''"
                @change="filterBy"
            >
                <option value="">Tous les statuts</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">
                    {{ s.label }}
                </option>
            </select>
        </div>
        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Poste</th>
                        <th>Demandeur</th>
                        <th>Contrat</th>
                        <th>Postes</th>
                        <th>Soumise le</th>
                        <th>Statut</th>
                        <th>Avis</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in requests.data" :key="r.id">
                        <td>
                            <Link
                                :href="`/interne/demandes/${r.id}`"
                                class="lien"
                                >{{ r.title }}</Link><br /><span
                                class="text-xs text-muted-foreground"
                                >{{ r.department }}</span
                            >
                        </td>
                        <td>{{ r.author }}</td>
                        <td>{{ r.contract }}</td>
                        <td>{{ r.positions_count }}</td>
                        <td>{{ r.submitted_at ?? '—' }}</td>
                        <td>
                            <StatutBadge
                                :value="r.status"
                                :label="r.status_label"
                            />
                        </td>
                        <td>
                            <Link
                                v-if="r.posting?.can_open"
                                :href="`/interne/avis/${r.posting.id}`"
                                class="lien"
                                >{{ r.posting.reference }}</Link><span v-else>{{
                                r.posting?.reference ?? '—'
                            }}</span>
                        </td>
                    </tr>
                    <tr v-if="!requests.data.length">
                        <td
                            colspan="7"
                            class="py-6 text-center text-muted-foreground"
                        >
                            Aucune demande.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="requests.links" />
    </Page>
</template>
