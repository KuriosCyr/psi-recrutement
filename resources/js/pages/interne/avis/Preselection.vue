<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import AvisPage from '@/components/app/AvisPage.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';
import { note } from '@/lib/format';

const props = defineProps<{
    posting: any;
    criteria: {
        id: number;
        label: string;
        type: string;
        max_score: number | null;
        weight: number;
    }[];
    evaluators: Record<number, string>;
    rows: any[];
    progress: any[];
    settings: Record<string, number>;
    can: { manage: boolean };
}>();

const base = `/interne/avis/${props.posting.id}/preselection`;
const suggestionLabels: Record<string, string> = {
    preselectionner: 'Présélectionner',
    ecarter: 'Écarter',
    arbitrage: 'Arbitrage requis',
    incomplet: 'Notes incomplètes : attendre',
};
const verdictLabels: Record<string, string> = {
    conforme: 'Conforme',
    ecarte: 'Écarté (majorité de non)',
    arbitrage: 'Égalité : arbitrage',
    en_attente: 'En attente',
};

// Décision du RH par dossier, préremplie par la proposition automatique. Rien n'est appliqué sans validation.
const pending = computed(() =>
    props.rows.filter((r) => r.status === 'en_examen'),
);
const choice = reactive<Record<number, string>>(
    Object.fromEntries(
        pending.value.map((r) => [
            r.id,
            r.suggestion === 'preselectionner'
                ? 'oui'
                : r.suggestion === 'ecarter'
                  ? 'non'
                  : 'attente',
        ]),
    ),
);
const form = useForm({
    selected: [] as number[],
    rejected: [] as number[],
    incomplete_reason: '',
    reason: `Note de présélection inférieure au seuil de ${props.settings.seuil_preselection}/100 ou critère éliminatoire non rempli`,
});
const counts = computed(() => ({
    oui: Object.values(choice).filter((c) => c === 'oui').length,
    non: Object.values(choice).filter((c) => c === 'non').length,
}));
// Décider alors qu'un évaluateur manque reste possible, mais il faut dire pourquoi.
const incomplete = computed(() =>
    pending.value.some(
        (r) => choice[r.id] !== 'attente' && r.evaluators < r.expected,
    ),
);
const submit = () => {
    if (
        !confirm(
            `Valider : ${counts.value.oui} dossier(s) présélectionné(s), ${counts.value.non} écarté(s) ?`,
        )
    ) {
        return;
    }

    form.transform((d) => ({
        ...d,
        selected: Object.keys(choice)
            .filter((id) => choice[+id] === 'oui')
            .map(Number),
        rejected: Object.keys(choice)
            .filter((id) => choice[+id] === 'non')
            .map(Number),
    })).post(`${base}/valider`, { preserveScroll: true });
};
const cell = (row: any, c: any) => row.criteria[c.id];
const values = (row: any, c: any) =>
    Object.entries(cell(row, c)?.values ?? {})
        .map(
            ([uid, v]) =>
                `${props.evaluators[+uid] ?? 'Membre'} : ${c.type === 'eliminatoire' ? (v ? 'oui' : 'non') : v}`,
        )
        .join(' · ');
</script>

<template>
    <AvisPage :posting="posting" current="preselection" title="Présélection">
        <section class="carte space-y-2" aria-labelledby="avancement">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="avancement" class="font-semibold">
                    Avancement des évaluateurs
                </h2>
                <button
                    v-if="can.manage"
                    type="button"
                    class="btn-secondaire btn-petit"
                    @click="
                        router.post(
                            `${base}/relances`,
                            {},
                            { preserveScroll: true },
                        )
                    "
                >
                    Relancer les membres en retard
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead>
                        <tr>
                            <th>Membre</th>
                            <th>Rôle</th>
                            <th>Dossiers notés</th>
                            <th>Reste à noter</th>
                            <th>Conflits déclarés</th>
                            <th>Sans déclaration</th>
                            <th>Dernière relance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(p, i) in progress" :key="i">
                            <td>{{ p.name }}</td>
                            <td>{{ p.role }}</td>
                            <td>{{ p.done }} / {{ p.total - p.conflicts }}</td>
                            <td>
                                <span
                                    :class="
                                        p.pending > 0
                                            ? 'etiquette bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200'
                                            : 'etiquette bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200'
                                    "
                                    >{{
                                        p.pending > 0
                                            ? `${p.pending} en retard`
                                            : 'Terminé'
                                    }}</span
                                >
                            </td>
                            <td>{{ p.conflicts }}</td>
                            <td>{{ p.undeclared }}</td>
                            <td>{{ p.last_reminded_at ?? '—' }}</td>
                        </tr>
                        <tr v-if="!progress.length">
                            <td
                                colspan="7"
                                class="py-4 text-center text-muted-foreground"
                            >
                                Aucun évaluateur. Composez le comité dans
                                l'onglet « Comité et grille ».
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="carte space-y-3" aria-labelledby="synthese">
            <h2 id="synthese" class="font-semibold">Synthèse des notes</h2>
            <p class="text-sm text-muted-foreground">
                Vue réservée au RH et au DRH. Seuil de présélection :
                {{ settings.seuil_preselection }}/100. Un écart entre
                évaluateurs est signalé à partir de {{ settings.seuil_ecart }} %
                du barème. Survolez une note pour voir le détail par évaluateur.
            </p>
            <form @submit.prevent="submit">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Candidat</th>
                                <th
                                    v-for="c in criteria"
                                    :key="c.id"
                                    class="max-w-40 whitespace-normal"
                                >
                                    {{ c.label }}<br /><span
                                        class="font-normal"
                                        >{{
                                            c.type === 'note'
                                                ? `/${c.max_score} · poids ${c.weight}`
                                                : 'éliminatoire'
                                        }}</span
                                    >
                                </th>
                                <th>Éliminatoires</th>
                                <th>Note /100</th>
                                <th>Proposition</th>
                                <th v-if="can.manage">Décision du RH</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td>
                                    <Link
                                        :href="`/interne/dossiers/${r.id}`"
                                        class="lien"
                                        >{{ r.full_name }}</Link
                                    >
                                    <br /><StatutBadge
                                        :value="r.status"
                                        :label="r.status_label"
                                    />
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ r.evaluators }} évaluateur(s) sur
                                        {{ r.expected }}</span
                                    >
                                    <span
                                        v-if="r.conflicts"
                                        class="etiquette ml-1"
                                        :title="`${r.conflicts} membre(s) en conflit d'intérêts ne notent pas ce dossier`"
                                        >{{ r.conflicts }} conflit(s)</span
                                    >
                                </td>
                                <td
                                    v-for="c in criteria"
                                    :key="c.id"
                                    :title="values(r, c)"
                                    :class="{
                                        'bg-amber-50 dark:bg-amber-500/10':
                                            cell(r, c)?.discrepancy,
                                    }"
                                >
                                    <template v-if="c.type === 'note'">{{
                                        note(cell(r, c)?.mean)
                                    }}</template>
                                    <template v-else>{{
                                        {
                                            conforme: 'Oui',
                                            ecarte: 'Non',
                                            arbitrage: 'Égalité',
                                            en_attente: '—',
                                        }[cell(r, c)?.outcome as string]
                                    }}</template>
                                    <span
                                        v-if="cell(r, c)?.discrepancy"
                                        class="block text-xs text-amber-900"
                                        >⚠ écart<template
                                            v-if="c.type === 'note'"
                                            >&nbsp;de
                                            {{
                                                cell(r, c).spread
                                            }}&nbsp;%</template
                                        ></span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            Object.keys(
                                                cell(r, c)?.values ?? {},
                                            ).length
                                        }}
                                        avis</span
                                    >
                                </td>
                                <td>{{ verdictLabels[r.verdict] }}</td>
                                <td class="font-semibold">
                                    {{ note(r.score) }}
                                </td>
                                <td>
                                    <span
                                        class="etiquette"
                                        :class="{
                                            'bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200':
                                                r.suggestion ===
                                                'preselectionner',
                                            'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200':
                                                r.suggestion === 'ecarter',
                                            'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200':
                                                r.suggestion === 'arbitrage',
                                        }"
                                        >{{
                                            suggestionLabels[r.suggestion]
                                        }}</span
                                    >
                                </td>
                                <td v-if="can.manage">
                                    <select
                                        v-if="r.status === 'en_examen'"
                                        v-model="choice[r.id]"
                                        class="champ min-w-40"
                                        :aria-label="`Décision pour ${r.full_name}`"
                                    >
                                        <option
                                            value="oui"
                                            :disabled="!r.evaluators"
                                        >
                                            Présélectionner
                                        </option>
                                        <option
                                            value="non"
                                            :disabled="!r.evaluators"
                                        >
                                            Écarter
                                        </option>
                                        <option value="attente">
                                            Laisser en examen
                                        </option>
                                    </select>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >Déjà traité</span
                                    >
                                </td>
                            </tr>
                            <tr v-if="!rows.length">
                                <td
                                    :colspan="criteria.length + 5"
                                    class="py-4 text-center text-muted-foreground"
                                >
                                    Aucun dossier à évaluer.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="can.manage && pending.length" class="mt-3 space-y-2">
                    <label for="reason" class="text-sm font-medium"
                        >Motif enregistré pour les dossiers écartés</label
                    >
                    <input
                        id="reason"
                        v-model="form.reason"
                        class="champ"
                        required
                    />
                    <p
                        v-if="form.errors.reason"
                        role="alert"
                        class="text-sm text-red-700 dark:text-red-300"
                    >
                        {{ form.errors.reason }}
                    </p>
                    <template v-if="incomplete">
                        <label
                            for="incomplete_reason"
                            class="text-sm font-medium"
                            >Des évaluateurs n'ont pas noté certains de ces
                            dossiers : pourquoi décider sans eux ?</label
                        >
                        <input
                            id="incomplete_reason"
                            v-model="form.incomplete_reason"
                            class="champ"
                            maxlength="300"
                            required
                        />
                        <p
                            v-if="form.errors.incomplete_reason"
                            role="alert"
                            class="text-sm text-red-700 dark:text-red-300"
                        >
                            {{ form.errors.incomplete_reason }}
                        </p>
                    </template>
                    <button
                        type="submit"
                        class="btn-primaire"
                        :disabled="form.processing"
                    >
                        Valider la liste ({{ counts.oui }} présélectionné(s),
                        {{ counts.non }} écarté(s))
                    </button>
                </div>
            </form>
        </section>
    </AvisPage>
</template>
