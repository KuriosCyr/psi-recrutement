<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import AvisPage from '@/components/app/AvisPage.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';
import { note } from '@/lib/format';

const props = defineProps<{
    posting: any;
    tests: {
        id: number;
        title: string;
        max_score: number;
        weight: number;
        threshold: number | null;
    }[];
    rows: any[];
    settings: Record<string, number>;
    pendingNotifications: number;
    can: { decide: boolean; notify: boolean };
}>();

const base = `/interne/avis/${props.posting.id}/synthese`;
const decided = ['retenu', 'reserve', 'non_retenu'];
const choice = reactive<Record<number, string>>(
    Object.fromEntries(
        props.rows.map((r) => [
            r.id,
            decided.includes(r.status) ? r.status : '',
        ]),
    ),
);
const form = useForm({ decisions: {} as Record<number, string>, reason: '' });
const retained = computed(
    () => Object.values(choice).filter((c) => c === 'retenu').length,
);
const save = () =>
    form
        .transform((d) => ({
            ...d,
            decisions: Object.fromEntries(
                Object.entries(choice).filter(([, v]) => v !== ''),
            ),
        }))
        .post(`${base}/decisions`, { preserveScroll: true });
const notify = () =>
    confirm(
        `Envoyer la réponse par e-mail à ${props.pendingNotifications} candidat(s) ?`,
    ) && router.post(`${base}/notifications`, {}, { preserveScroll: true });
const testCell = (row: any, id: number) =>
    row.tests[id]?.absent ? 'Absent' : note(row.tests[id]?.score);
</script>

<template>
    <AvisPage
        :posting="posting"
        current="synthese"
        title="Synthèse et décision"
    >
        <p class="text-sm text-muted-foreground">
            Note finale = présélection × {{ settings.poids_preselection }} % +
            épreuves × {{ settings.poids_epreuves }} %. Absent = 0. Sous le
            seuil d'une épreuve = non classable (NC). Ex aequo = même rang. Le
            détail des règles est dans le document « Règles de calcul ».
        </p>

        <section
            v-if="can.notify || pendingNotifications"
            class="carte flex flex-wrap items-center justify-between gap-2"
        >
            <p v-if="!pendingNotifications" class="text-sm">
                Tous les candidats concernés ont reçu une réponse.
            </p>
            <p v-else class="text-sm">
                {{ pendingNotifications }} candidat(s) n'ont pas encore reçu de
                réponse
                {{
                    posting.status === 'annule'
                        ? "(ils recevront l'annonce de l'annulation)"
                        : '(retenu, réserve ou regret)'
                }}.
            </p>
            <button
                v-if="can.notify && pendingNotifications"
                type="button"
                class="btn-primaire"
                @click="notify"
            >
                Envoyer les réponses aux candidats
            </button>
            <p v-if="!can.notify" class="text-sm text-muted-foreground">
                Les réponses partent après la validation du rapport final par le
                DRH.
            </p>
        </section>

        <form class="space-y-3" @submit.prevent="save">
            <div class="overflow-x-auto rounded-lg border">
                <table class="tableau">
                    <thead>
                        <tr>
                            <th>Rang</th>
                            <th>Candidat</th>
                            <th>Présél. /100</th>
                            <th
                                v-for="t in tests"
                                :key="t.id"
                                class="max-w-32 whitespace-normal"
                            >
                                {{ t.title }} /{{ t.max_score
                                }}<span
                                    v-if="t.threshold !== null"
                                    class="block font-normal"
                                    >seuil {{ t.threshold }}</span
                                >
                            </th>
                            <th>Épreuves /100</th>
                            <th>Finale /100</th>
                            <th>Décision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in rows"
                            :key="r.id"
                            :class="{
                                'bg-red-50 dark:bg-red-500/10': !r.classable,
                            }"
                        >
                            <td class="text-base font-semibold">
                                {{ r.rank ?? (r.classable ? '—' : 'NC') }}
                            </td>
                            <td>
                                <Link
                                    :href="`/interne/dossiers/${r.id}`"
                                    class="lien"
                                    >{{ r.full_name }}</Link
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ r.reference
                                    }}<template v-if="r.gender">
                                        · {{ r.gender }}</template
                                    ></span
                                >
                                <span
                                    v-if="!r.classable"
                                    class="block text-xs font-medium text-red-800 dark:text-red-300"
                                    >Non classable :
                                    {{ r.reasons.join(', ') }}</span
                                >
                                <span
                                    v-else-if="!r.complete"
                                    class="block text-xs text-amber-800 dark:text-amber-300"
                                    >Notes incomplètes<template
                                        v-if="r.missing.length"
                                    >
                                        :
                                        {{ r.missing.join(', ') }}</template
                                    ></span
                                >
                            </td>
                            <td>{{ note(r.screening) }}</td>
                            <td v-for="t in tests" :key="t.id">
                                {{ testCell(r, t.id) }}
                            </td>
                            <td>{{ note(r.tests_score) }}</td>
                            <td class="text-base font-semibold">
                                {{ note(r.final) }}
                            </td>
                            <td>
                                <select
                                    v-if="can.decide"
                                    v-model="choice[r.id]"
                                    class="champ min-w-36"
                                    :aria-label="`Décision pour ${r.full_name}`"
                                >
                                    <option value="">À décider</option>
                                    <option value="retenu">Retenu</option>
                                    <option value="reserve">
                                        Liste de réserve
                                    </option>
                                    <option value="non_retenu">
                                        Non retenu
                                    </option>
                                </select>
                                <StatutBadge
                                    v-else
                                    :value="r.status"
                                    :label="
                                        r.status_label +
                                        (r.reserve_rank
                                            ? ` n° ${r.reserve_rank}`
                                            : '')
                                    "
                                />
                                <span
                                    v-if="r.reserve_rank && can.decide"
                                    class="block text-xs text-muted-foreground"
                                    >Réserve n° {{ r.reserve_rank }}</span
                                >
                                <span
                                    v-if="r.notified"
                                    class="block text-xs text-muted-foreground"
                                    >Réponse envoyée</span
                                >
                                <span
                                    v-if="r.status === 'retenu'"
                                    class="block text-xs"
                                >
                                    Export SIRH :
                                    <a
                                        :href="`/interne/dossiers/${r.id}/export-sirh.json`"
                                        class="lien"
                                        >JSON</a
                                    >
                                    ·
                                    <a
                                        :href="`/interne/dossiers/${r.id}/export-sirh.xlsx`"
                                        class="lien"
                                        >Excel</a
                                    >
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                :colspan="tests.length + 6"
                                class="py-6 text-center text-muted-foreground"
                            >
                                Aucun candidat présélectionné pour le moment.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="can.decide && rows.length" class="carte space-y-2">
                <p
                    class="text-sm"
                    :class="{
                        'font-medium text-amber-800 dark:text-amber-300':
                            retained > posting.positions_count,
                    }"
                >
                    {{ retained }} candidat(s) retenu(s) pour
                    {{ posting.positions_count }} poste(s). La liste de réserve
                    est classée automatiquement dans l'ordre du classement.
                </p>
                <label for="reason" class="text-sm font-medium"
                    >Motif (obligatoire seulement pour revenir sur un « non
                    retenu »)</label
                >
                <input id="reason" v-model="form.reason" class="champ" />
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Enregistrer les décisions
                </button>
            </div>
            <p
                v-else-if="!can.decide && posting.status !== 'termine'"
                class="text-sm text-muted-foreground"
            >
                Les décisions se saisissent à l'étape « Délibération ».
            </p>
        </form>
    </AvisPage>
</template>
