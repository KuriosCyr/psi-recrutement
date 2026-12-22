<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    posting?: any;
    types: Option[];
    contracts: Option[];
    questionTypes: Option[];
    departments: { id: number; name: string }[];
    defaults: Record<string, number>;
}>();

const p = props.posting;
const form = useForm({
    title: p?.title ?? '',
    type: p?.type ?? 'offre',
    contract_type: p?.contract_type ?? 'cdd',
    department_id: p?.department_id ?? null,
    location: p?.location ?? 'Cotonou',
    positions_count: p?.positions_count ?? 1,
    summary: p?.summary ?? '',
    description: p?.description ?? '',
    profile: p?.profile ?? '',
    opens_at: p?.opens_at ?? '',
    closes_at: p?.closes_at ?? '',
    settings: {
        poids_preselection: p?.settings?.poids_preselection ?? null,
        poids_epreuves: p?.settings?.poids_epreuves ?? null,
        seuil_preselection: p?.settings?.seuil_preselection ?? null,
        seuil_ecart: p?.settings?.seuil_ecart ?? null,
    } as Record<string, number | null>,
    rules_reason: '',
    questions: (p?.questions ?? []) as {
        id?: number;
        label: string;
        type: string;
        options: string[];
        required: boolean;
    }[],
});

const settingLabels: Record<string, string> = {
    poids_preselection: 'Poids de la présélection (%)',
    poids_epreuves: 'Poids des épreuves (%)',
    seuil_preselection: 'Seuil de présélection (/100)',
    seuil_ecart: 'Écart à signaler (% du barème)',
};
const err = (key: string) => (form.errors as Record<string, string>)[key];
/** Un seul poids saisi : l'autre sera son complément à 100, pas la valeur par défaut. */
const hintFor = (key: string) => {
    const others: Record<string, string> = {
        poids_preselection: 'poids_epreuves',
        poids_epreuves: 'poids_preselection',
    };
    const settings = form.settings as Record<string, unknown>;
    const other = settings[others[key]];
    const empty = (v: unknown) => v === null || v === undefined || v === '';

    return empty(settings[key]) && !empty(other)
        ? `Laissé vide : ${100 - Number(other)} (total 100 %)`
        : `Par défaut : ${props.defaults[key]}`;
};
const addQuestion = () =>
    form.questions.push({
        label: '',
        type: 'texte',
        options: [],
        required: false,
    });
const submit = () =>
    p ? form.put(`/interne/avis/${p.id}`) : form.post('/interne/avis');
</script>

<template>
    <Page
        :title="
            p ? `Modifier l'avis ${p.reference}` : 'Nouvel avis de recrutement'
        "
        :breadcrumbs="[
            { title: 'Avis de recrutement', href: '/interne/avis' },
            { title: p ? p.reference : 'Nouveau', href: '#' },
        ]"
    >
        <form class="max-w-4xl space-y-6" novalidate @submit.prevent="submit">
            <section class="carte space-y-4">
                <h2 class="font-semibold">Poste</h2>
                <Champ
                    id="title"
                    label="Intitulé"
                    :error="form.errors.title"
                    required
                >
                    <input
                        id="title"
                        v-model="form.title"
                        type="text"
                        class="champ"
                        required
                    />
                </Champ>
                <div class="grid gap-4 sm:grid-cols-3">
                    <Champ
                        id="type"
                        label="Type d'avis"
                        :error="form.errors.type"
                        required
                    >
                        <select id="type" v-model="form.type" class="champ">
                            <option
                                v-for="o in types"
                                :key="o.value"
                                :value="o.value"
                            >
                                {{ o.label }}
                            </option>
                        </select>
                    </Champ>
                    <Champ
                        id="contract_type"
                        label="Type de contrat"
                        :error="form.errors.contract_type"
                        required
                    >
                        <select
                            id="contract_type"
                            v-model="form.contract_type"
                            class="champ"
                        >
                            <option
                                v-for="o in contracts"
                                :key="o.value"
                                :value="o.value"
                            >
                                {{ o.label }}
                            </option>
                        </select>
                    </Champ>
                    <Champ
                        id="department_id"
                        label="Département"
                        :error="form.errors.department_id"
                    >
                        <select
                            id="department_id"
                            v-model="form.department_id"
                            class="champ"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="d in departments"
                                :key="d.id"
                                :value="d.id"
                            >
                                {{ d.name }}
                            </option>
                        </select>
                    </Champ>
                    <Champ
                        id="location"
                        label="Lieu"
                        :error="form.errors.location"
                        required
                    >
                        <input
                            id="location"
                            v-model="form.location"
                            type="text"
                            class="champ"
                            required
                        />
                    </Champ>
                    <Champ
                        id="positions_count"
                        label="Nombre de postes"
                        :error="form.errors.positions_count"
                        required
                    >
                        <input
                            id="positions_count"
                            v-model="form.positions_count"
                            type="number"
                            min="1"
                            class="champ"
                            required
                        />
                    </Champ>
                </div>
                <Champ
                    id="summary"
                    label="Résumé (300 caractères, affiché dans la liste et les moteurs de recherche)"
                    :error="form.errors.summary"
                >
                    <input
                        id="summary"
                        v-model="form.summary"
                        type="text"
                        maxlength="300"
                        class="champ"
                    />
                </Champ>
                <Champ
                    id="description"
                    label="Description du poste"
                    hint="Mise en forme simple : une ligne vide entre les paragraphes, « - » en début de ligne pour une liste, **gras**."
                    :error="form.errors.description"
                    required
                >
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="10"
                        class="champ"
                        required
                    />
                </Champ>
                <Champ
                    id="profile"
                    label="Profil recherché"
                    :error="form.errors.profile"
                >
                    <textarea
                        id="profile"
                        v-model="form.profile"
                        rows="6"
                        class="champ"
                    />
                </Champ>
            </section>

            <section class="carte space-y-4">
                <h2 class="font-semibold">Dates</h2>
                <p class="text-sm text-muted-foreground">
                    L'avis apparaît sur le portail à la date d'ouverture et se
                    clôt automatiquement à la date de clôture.
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="opens_at"
                        label="Ouverture"
                        :error="form.errors.opens_at"
                        ><input
                            id="opens_at"
                            v-model="form.opens_at"
                            type="datetime-local"
                            class="champ"
                    /></Champ>
                    <Champ
                        id="closes_at"
                        label="Clôture"
                        :error="form.errors.closes_at"
                        ><input
                            id="closes_at"
                            v-model="form.closes_at"
                            type="datetime-local"
                            class="champ"
                    /></Champ>
                </div>
            </section>

            <section class="carte space-y-4">
                <h2 class="font-semibold">Questions propres à cet avis</h2>
                <div
                    v-for="(q, i) in form.questions"
                    :key="i"
                    class="space-y-3 rounded-md border p-3"
                >
                    <div class="grid gap-3 sm:grid-cols-[1fr_14rem]">
                        <Champ
                            :id="`q-label-${i}`"
                            :label="`Question ${i + 1}`"
                            :error="err(`questions.${i}.label`)"
                            required
                        >
                            <input
                                :id="`q-label-${i}`"
                                v-model="q.label"
                                type="text"
                                class="champ"
                                required
                            />
                        </Champ>
                        <Champ :id="`q-type-${i}`" label="Type de réponse">
                            <select
                                :id="`q-type-${i}`"
                                v-model="q.type"
                                class="champ"
                            >
                                <option
                                    v-for="o in questionTypes"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </select>
                        </Champ>
                    </div>
                    <Champ
                        v-if="q.type === 'choix'"
                        :id="`q-options-${i}`"
                        label="Choix proposés (un par ligne)"
                        :error="err(`questions.${i}.options`)"
                    >
                        <textarea
                            :id="`q-options-${i}`"
                            rows="3"
                            class="champ"
                            :value="q.options.join('\n')"
                            @input="
                                q.options = (
                                    $event.target as HTMLTextAreaElement
                                ).value.split('\n')
                            "
                        />
                    </Champ>
                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 text-sm"
                            ><input
                                v-model="q.required"
                                type="checkbox"
                                class="size-4"
                            />
                            Réponse obligatoire</label
                        >
                        <button
                            type="button"
                            class="btn-secondaire btn-petit"
                            @click="form.questions.splice(i, 1)"
                        >
                            Retirer
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    class="btn-secondaire"
                    @click="addQuestion"
                >
                    Ajouter une question
                </button>
            </section>

            <section class="carte space-y-4">
                <h2 class="font-semibold">Règles de calcul de cet avis</h2>
                <p class="text-sm text-muted-foreground">
                    <template v-if="p?.rules_locked"
                        >Des notes existent : ces règles sont figées. Seul le
                        DRH peut les corriger, avec un motif.</template
                    ><template v-else
                        >Laissez vide pour appliquer les valeurs par défaut de
                        l'organisation.</template
                    >
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        v-for="(label, key) in settingLabels"
                        :id="key"
                        :key="key"
                        :label="label"
                        :hint="hintFor(key)"
                        :error="err(`settings.${key}`)"
                    >
                        <input
                            :id="key"
                            v-model="form.settings[key]"
                            type="number"
                            min="0"
                            max="100"
                            step="0.5"
                            class="champ"
                        />
                    </Champ>
                </div>
                <Champ
                    v-if="p?.rules_locked"
                    id="rules_reason"
                    label="Motif du changement de règle"
                    :error="err('rules_reason')"
                >
                    <input
                        id="rules_reason"
                        v-model="form.rules_reason"
                        type="text"
                        class="champ"
                    />
                </Champ>
            </section>

            <div class="flex gap-2">
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Enregistrer
                </button>
                <Link
                    :href="p ? `/interne/avis/${p.id}` : '/interne/avis'"
                    class="btn-secondaire"
                    >Annuler</Link
                >
            </div>
        </form>
    </Page>
</template>
