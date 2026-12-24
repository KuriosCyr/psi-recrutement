<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AvisPage from '@/components/app/AvisPage.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    posting: any;
    applications: any;
    filters: Record<string, string>;
    options: { statuses: Option[]; sources: Option[]; genders: Option[] };
    duplicatesCount: number;
    can: { manage: boolean };
}>();

const base = `/interne/avis/${props.posting.id}/dossiers`;
const f = reactive({
    q: '',
    statut: '',
    source: '',
    genre: '',
    doublons: '',
    tri: 'date',
    sens: '',
    ...props.filters,
});
const query = () =>
    Object.fromEntries(
        Object.entries(f).filter(([, v]) => v !== '' && v !== null),
    );
const search = () =>
    router.get(base, query(), { preserveState: true, preserveScroll: true });
const sortBy = (key: string) => {
    f.sens = f.tri === key && f.sens !== 'desc' ? 'desc' : 'asc';
    f.tri = key;
    search();
};
const exportUrl = computed(
    () =>
        `${base}/export?${new URLSearchParams(query() as Record<string, string>)}`,
);

// Sélection multiple et action en masse
const selected = ref<number[]>([]);
const allSelected = computed(
    () =>
        props.applications.data.length > 0 &&
        props.applications.data.every((a: any) =>
            selected.value.includes(a.id),
        ),
);
const toggleAll = () =>
    (selected.value = allSelected.value
        ? []
        : props.applications.data.map((a: any) => a.id));
const bulk = useForm({ ids: [] as number[], status: '', reason: '' });
const applyBulk = () => {
    if (
        !confirm(
            `Appliquer ce changement de statut à ${selected.value.length} dossier(s) ?`,
        )
    ) {
        return;
    }

    bulk.transform((d) => ({ ...d, ids: selected.value })).post(
        `${base}/actions`,
        {
            preserveScroll: true,
            onSuccess: () => ((selected.value = []), bulk.reset()),
        },
    );
};
</script>

<template>
    <AvisPage :posting="posting" current="dossiers" title="Dossiers">
        <template #actions>
            <a :href="exportUrl" class="btn-secondaire">Exporter (Excel)</a>
            <Link
                v-if="can.manage"
                :href="`${base}/saisie`"
                class="btn-primaire"
                >Saisir un dossier reçu par e-mail ou papier</Link
            >
        </template>

        <form
            class="grid gap-2 sm:grid-cols-2 xl:grid-cols-[minmax(14rem,2fr)_repeat(3,minmax(10.5rem,1fr))_auto]"
            role="search"
            @submit.prevent="search"
        >
            <div class="sm:col-span-2 xl:col-span-1">
                <label for="q" class="sr-only">Rechercher</label
                ><input
                    id="q"
                    v-model="f.q"
                    type="search"
                    class="champ"
                    placeholder="Nom, e-mail, téléphone, n° de dossier"
                />
            </div>
            <div>
                <label for="statut" class="sr-only">Statut</label
                ><select
                    id="statut"
                    v-model="f.statut"
                    class="champ"
                    @change="search"
                >
                    <option value="">Tous les statuts</option>
                    <option
                        v-for="o in options.statuses"
                        :key="o.value"
                        :value="o.value"
                    >
                        {{ o.label }}
                    </option>
                </select>
            </div>
            <div>
                <label for="source" class="sr-only">Source</label
                ><select
                    id="source"
                    v-model="f.source"
                    class="champ"
                    @change="search"
                >
                    <option value="">Toutes les sources</option>
                    <option
                        v-for="o in options.sources"
                        :key="o.value"
                        :value="o.value"
                    >
                        {{ o.label }}
                    </option>
                </select>
            </div>
            <div>
                <label for="genre" class="sr-only">Genre</label
                ><select
                    id="genre"
                    v-model="f.genre"
                    class="champ"
                    @change="search"
                >
                    <option value="">Tous les genres</option>
                    <option
                        v-for="o in options.genders"
                        :key="o.value"
                        :value="o.value"
                    >
                        {{ o.label }}
                    </option>
                </select>
            </div>
            <button type="submit" class="btn-secondaire">Filtrer</button>
        </form>
        <label v-if="duplicatesCount" class="flex items-center gap-2 text-sm">
            <input
                v-model="f.doublons"
                type="checkbox"
                true-value="1"
                false-value=""
                class="size-4"
                @change="search"
            />
            Afficher seulement les doublons possibles ({{ duplicatesCount }}
            dossiers partagent un e-mail ou un téléphone)
        </label>

        <form
            v-if="can.manage && selected.length"
            class="carte flex flex-wrap items-end gap-2"
            aria-label="Action en masse"
            @submit.prevent="applyBulk"
        >
            <p class="w-full text-sm font-medium">
                {{ selected.length }} dossier(s) sélectionné(s)
            </p>
            <div>
                <label for="bulk-status" class="text-xs">Nouveau statut</label
                ><select
                    id="bulk-status"
                    v-model="bulk.status"
                    class="champ"
                    required
                >
                    <option value="" disabled>Choisir…</option>
                    <option
                        v-for="o in options.statuses"
                        :key="o.value"
                        :value="o.value"
                    >
                        {{ o.label }}
                    </option>
                </select>
            </div>
            <div class="min-w-64 flex-1">
                <label for="bulk-reason" class="text-xs"
                    >Motif (obligatoire pour écarter ou repêcher)</label
                ><input
                    id="bulk-reason"
                    v-model="bulk.reason"
                    type="text"
                    class="champ"
                />
            </div>
            <button
                type="submit"
                class="btn-primaire"
                :disabled="bulk.processing || !bulk.status"
            >
                Appliquer
            </button>
        </form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th v-if="can.manage">
                            <input
                                type="checkbox"
                                class="size-4"
                                :checked="allSelected"
                                aria-label="Tout sélectionner"
                                @change="toggleAll"
                            />
                        </th>
                        <th>
                            <button
                                type="button"
                                class="font-medium underline-offset-2 hover:underline"
                                @click="sortBy('nom')"
                            >
                                Candidat
                            </button>
                        </th>
                        <th>Contact</th>
                        <th>
                            <button
                                type="button"
                                class="font-medium hover:underline"
                                @click="sortBy('ville')"
                            >
                                Ville
                            </button>
                        </th>
                        <th>Source</th>
                        <th>
                            <button
                                type="button"
                                class="font-medium hover:underline"
                                @click="sortBy('date')"
                            >
                                Reçu le
                            </button>
                        </th>
                        <th>
                            <button
                                type="button"
                                class="font-medium hover:underline"
                                @click="sortBy('statut')"
                            >
                                Statut
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in applications.data" :key="a.id">
                        <td v-if="can.manage">
                            <input
                                v-model="selected"
                                type="checkbox"
                                class="size-4"
                                :value="a.id"
                                :aria-label="`Sélectionner ${a.full_name}`"
                            />
                        </td>
                        <td>
                            <Link
                                :href="`/interne/dossiers/${a.id}`"
                                class="lien"
                                >{{ a.full_name }}</Link
                            >
                            <span
                                v-if="a.duplicate"
                                class="etiquette ml-1 bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200"
                                >Doublon possible</span
                            >
                            <br /><span class="text-xs text-muted-foreground">{{
                                a.reference
                            }}</span>
                        </td>
                        <td class="text-xs">
                            {{ a.email }}<br />{{ a.phone }}
                        </td>
                        <td>{{ a.city }}</td>
                        <td>{{ a.source }}</td>
                        <td class="whitespace-nowrap">{{ a.submitted_at }}</td>
                        <td>
                            <StatutBadge
                                :value="a.status"
                                :label="
                                    a.status_label +
                                    (a.reserve_rank
                                        ? ` n° ${a.reserve_rank}`
                                        : '')
                                "
                            />
                        </td>
                    </tr>
                    <tr v-if="!applications.data.length">
                        <td
                            colspan="7"
                            class="py-6 text-center text-muted-foreground"
                        >
                            Aucun dossier.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-sm text-muted-foreground">
            {{ applications.total }} dossier(s)
        </p>
        <Pagination :links="applications.links" />
    </AvisPage>
</template>
