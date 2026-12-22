<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Page from '@/components/app/Page.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

const props = defineProps<{
    postings: any;
    statuses: { value: string; label: string }[];
    filters: { statut: string | null; q: string | null };
}>();
const f = reactive({
    statut: props.filters.statut ?? '',
    q: props.filters.q ?? '',
});
const search = () =>
    router.get(
        '/interne/avis',
        { statut: f.statut || undefined, q: f.q || undefined },
        { preserveState: true },
    );
</script>

<template>
    <Page title="Avis de recrutement">
        <template #actions
            ><Link href="/interne/avis/create" class="btn-primaire"
                >Nouvel avis</Link
            ></template
        >
        <form
            class="flex flex-wrap gap-2"
            role="search"
            @submit.prevent="search"
        >
            <label for="q" class="sr-only">Rechercher</label>
            <input
                id="q"
                v-model="f.q"
                type="search"
                class="champ max-w-xs"
                placeholder="Titre ou référence"
            />
            <label for="statut" class="sr-only">Étape</label>
            <select
                id="statut"
                v-model="f.statut"
                class="champ max-w-xs"
                @change="search"
            >
                <option value="">Toutes les étapes</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">
                    {{ s.label }}
                </option>
            </select>
            <button type="submit" class="btn-secondaire">Filtrer</button>
        </form>
        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Poste</th>
                        <th>Type</th>
                        <th>Lieu</th>
                        <th>Clôture</th>
                        <th>Dossiers</th>
                        <th>Étape</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in postings.data" :key="p.id">
                        <td class="whitespace-nowrap">{{ p.reference }}</td>
                        <td>
                            <Link
                                :href="
                                    p.can_open
                                        ? `/interne/avis/${p.id}`
                                        : `/interne/avis/${p.id}/evaluation`
                                "
                                class="lien"
                                >{{ p.title }}</Link><br /><span
                                class="text-xs text-muted-foreground"
                                >{{ p.department }}</span
                            >
                        </td>
                        <td>{{ p.type }}</td>
                        <td>{{ p.location }}</td>
                        <td class="whitespace-nowrap">
                            {{ p.closes_at ?? '—' }}
                        </td>
                        <td>
                            <Link
                                v-if="p.can_open"
                                :href="`/interne/avis/${p.id}/dossiers`"
                                class="lien"
                                >{{ p.applications_count }}</Link
                            >
                            <span v-else>{{ p.applications_count }}</span>
                        </td>
                        <td>
                            <StatutBadge
                                :value="p.status"
                                :label="p.status_label"
                            />
                        </td>
                    </tr>
                    <tr v-if="!postings.data.length">
                        <td
                            colspan="7"
                            class="py-6 text-center text-muted-foreground"
                        >
                            Aucun avis.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="postings.links" />
    </Page>
</template>
