<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AvisPage from '@/components/app/AvisPage.vue';
import EpreuveForm from '@/components/app/EpreuveForm.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

const props = defineProps<{
    posting: any;
    test: any;
    types: { value: string; label: string }[];
    participants: any[];
    questions: { id?: number; label: string; max_score: number }[];
    questionsLocked: boolean;
    rulesLocked: boolean;
    qcm: null | { selected: number[]; bank: any[]; locked: boolean };
    can: { manage: boolean; convoke: boolean; results: boolean };
}>();

const base = `/interne/epreuves/${props.test.id}`;
const opts = { preserveScroll: true };
const gridBased = computed(
    () => props.test.type === 'entretien' && props.questions.length > 0,
);
const autoScored = computed(() => gridBased.value || props.test.type === 'qcm');

const edit = useForm({
    ...props.test,
    scheduled_at: props.test.scheduled_at_input ?? '',
    rules_reason: '',
});
const editing = ref(false);
const destroy = () =>
    confirm('Supprimer cette épreuve ?') && router.delete(base);

// Convocations
const toConvoke = ref<number[]>(
    props.participants.filter((p) => p.convocable).map((p) => p.id),
);
const convoke = () =>
    confirm(
        `Envoyer la convocation par e-mail à ${toConvoke.value.length} candidat(s) ?`,
    ) && router.post(`${base}/convocations`, { ids: toConvoke.value }, opts);

// Notes en masse
const convoked = computed(() =>
    props.participants.filter((p) => p.convoked_at),
);
const results = useForm({
    results: Object.fromEntries(
        props.participants
            .filter((p) => p.convoked_at)
            .map((p) => [
                p.id,
                { score: p.score, absent: p.absent, comment: p.comment ?? '' },
            ]),
    ) as Record<
        number,
        { score: number | null; absent: boolean; comment: string }
    >,
});
const resultError = computed(() => Object.values(results.errors)[0]);

// Grille d'entretien et QCM
const grid = useForm({ questions: props.questions.map((q) => ({ ...q })) });
const qcmForm = useForm({ question_ids: [...(props.qcm?.selected ?? [])] });
</script>

<template>
    <AvisPage :posting="posting" current="epreuves" :title="test.title">
        <template #actions>
            <a :href="`${base}/emargement`" class="btn-secondaire"
                >Liste d'émargement (PDF)</a
            >
            <button
                v-if="can.manage"
                type="button"
                class="btn-secondaire"
                @click="editing = !editing"
            >
                Modifier
            </button>
            <button
                v-if="can.manage && test.deletable"
                type="button"
                class="btn-secondaire"
                @click="destroy"
            >
                Supprimer
            </button>
        </template>
        <p class="text-sm">
            <Link :href="`/interne/avis/${posting.id}/epreuves`" class="lien"
                >← Toutes les épreuves</Link
            >
        </p>

        <dl class="carte grid gap-2 text-sm sm:grid-cols-4">
            <div>
                <dt class="text-muted-foreground">Type</dt>
                <dd>{{ test.type_label }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Date</dt>
                <dd>{{ test.scheduled_at ?? 'À préciser' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Lieu</dt>
                <dd>
                    {{
                        test.type === 'qcm'
                            ? `En ligne · ${test.duration_minutes} min`
                            : (test.location ?? test.visio_link ?? '—')
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Notation</dt>
                <dd>
                    /{{ test.max_score }} · poids {{ test.weight
                    }}<span v-if="test.eliminatory_threshold !== null">
                        · seuil {{ test.eliminatory_threshold }}</span
                    >
                </dd>
            </div>
        </dl>

        <form
            v-if="editing"
            class="carte space-y-3"
            novalidate
            @submit.prevent="
                edit.put(base, { ...opts, onSuccess: () => (editing = false) })
            "
        >
            <EpreuveForm
                :form="edit"
                :types="types"
                :lock-type="participants.some((p) => p.convoked_at)"
                :rules-locked="rulesLocked"
            />
            <button
                type="submit"
                class="btn-primaire"
                :disabled="edit.processing"
            >
                Enregistrer
            </button>
        </form>

        <section
            v-if="test.type === 'entretien'"
            class="carte space-y-3"
            aria-labelledby="grille"
        >
            <h2 id="grille" class="font-semibold">
                Grille d'entretien structurée
            </h2>
            <p class="text-sm text-muted-foreground">
                Chaque membre note chaque question ; la note de l'épreuve est la
                moyenne des membres, ramenée au barème. Sans question, le RH
                saisit directement la note.
            </p>
            <p
                v-if="questionsLocked"
                class="rounded-md border bg-muted p-2 text-sm"
            >
                Grille verrouillée : des notes ont été saisies.
            </p>
            <form
                class="space-y-2"
                @submit.prevent="grid.put(`${base}/questions`, opts)"
            >
                <div
                    v-for="(q, i) in grid.questions"
                    :key="i"
                    class="grid gap-2 sm:grid-cols-[1fr_8rem_auto]"
                >
                    <div>
                        <label :for="`iq-${i}`" class="sr-only"
                            >Question {{ i + 1 }}</label
                        ><input
                            :id="`iq-${i}`"
                            v-model="q.label"
                            class="champ"
                            :disabled="questionsLocked || !can.manage"
                            :placeholder="`Question ${i + 1}`"
                            required
                        />
                    </div>
                    <div>
                        <label :for="`iqm-${i}`" class="sr-only">Barème</label
                        ><input
                            :id="`iqm-${i}`"
                            v-model="q.max_score"
                            type="number"
                            min="1"
                            step="0.5"
                            class="champ"
                            :disabled="questionsLocked || !can.manage"
                            aria-label="Barème de la question"
                        />
                    </div>
                    <button
                        v-if="can.manage && !questionsLocked"
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="grid.questions.splice(i, 1)"
                    >
                        Retirer
                    </button>
                </div>
                <div v-if="can.manage && !questionsLocked" class="flex gap-2">
                    <button
                        type="button"
                        class="btn-secondaire"
                        @click="
                            grid.questions.push({ label: '', max_score: 5 })
                        "
                    >
                        Ajouter une question
                    </button>
                    <button
                        type="submit"
                        class="btn-primaire"
                        :disabled="grid.processing"
                    >
                        Enregistrer la grille
                    </button>
                </div>
            </form>
        </section>

        <section v-if="qcm" class="carte space-y-3" aria-labelledby="qcm">
            <h2 id="qcm" class="font-semibold">
                Questions du QCM ({{ qcmForm.question_ids.length }} retenue(s))
            </h2>
            <p v-if="qcm.locked" class="rounded-md border bg-muted p-2 text-sm">
                QCM verrouillé : un candidat a commencé le test.
            </p>
            <p v-if="!qcm.bank.length" class="text-sm">
                La banque est vide.
                <Link href="/interne/qcm-questions" class="lien"
                    >Ajouter des questions</Link
                >
            </p>
            <form
                class="space-y-2"
                @submit.prevent="qcmForm.put(`${base}/qcm`, opts)"
            >
                <ul
                    class="max-h-72 space-y-1 overflow-y-auto rounded border p-2 text-sm"
                >
                    <li v-for="q in qcm.bank" :key="q.id">
                        <label class="flex items-start gap-2"
                            ><input
                                v-model="qcmForm.question_ids"
                                type="checkbox"
                                :value="q.id"
                                class="mt-0.5 size-4"
                                :disabled="qcm.locked || !can.manage"
                            />
                            <span
                                ><span
                                    v-if="q.category"
                                    class="etiquette mr-1"
                                    >{{ q.category }}</span
                                >{{ q.text }}
                                <span class="text-muted-foreground"
                                    >({{ q.points }} pt)</span
                                ></span
                            ></label
                        >
                    </li>
                </ul>
                <p
                    v-if="qcmForm.errors.question_ids"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ qcmForm.errors.question_ids }}
                </p>
                <button
                    v-if="can.manage && !qcm.locked"
                    type="submit"
                    class="btn-primaire"
                    :disabled="qcmForm.processing"
                >
                    Enregistrer la sélection
                </button>
            </form>
        </section>

        <section class="carte space-y-3" aria-labelledby="participants">
            <h2 id="participants" class="font-semibold">
                Candidats, convocations et notes
            </h2>
            <p
                v-if="!can.convoke && can.manage"
                class="text-sm text-muted-foreground"
            >
                Les convocations s'envoient quand l'avis est à l'étape «
                Épreuves ».
            </p>
            <p v-if="autoScored" class="text-sm text-muted-foreground">
                La note est calculée automatiquement ({{
                    test.type === 'qcm'
                        ? 'correction du QCM'
                        : 'moyenne des grilles des membres'
                }}). Vous pouvez seulement signaler une absence.
            </p>
            <p
                v-if="resultError"
                role="alert"
                class="text-sm text-red-700 dark:text-red-300"
            >
                {{ resultError }}
            </p>
            <form @submit.prevent="results.put(`${base}/notes`, opts)">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Candidat</th>
                                <th>Statut</th>
                                <th>Convocation</th>
                                <th>Absent</th>
                                <th>Note /{{ test.max_score }}</th>
                                <th>Observation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in participants"
                                :key="p.id"
                                :class="{
                                    'bg-red-50 dark:bg-red-500/10':
                                        p.below_threshold,
                                }"
                            >
                                <td>
                                    <Link
                                        :href="`/interne/dossiers/${p.id}`"
                                        class="lien"
                                        >{{ p.full_name }}</Link><br /><span
                                        class="text-xs text-muted-foreground"
                                        >{{ p.reference }}</span
                                    >
                                </td>
                                <td>
                                    <StatutBadge
                                        :value="p.status"
                                        :label="p.status_label"
                                    />
                                </td>
                                <td>
                                    <template v-if="p.convoked_at"
                                        >Envoyée le {{ p.convoked_at
                                        }}<span
                                            v-if="p.reminded"
                                            class="block text-xs text-muted-foreground"
                                            >Rappel envoyé</span
                                        >
                                        <span
                                            v-if="p.qcm_state"
                                            class="block text-xs"
                                            >QCM {{ p.qcm_state }}</span
                                        ></template
                                    >
                                    <label
                                        v-else-if="p.convocable && can.convoke"
                                        class="flex items-center gap-1"
                                        ><input
                                            v-model="toConvoke"
                                            type="checkbox"
                                            :value="p.id"
                                            class="size-4"
                                        />
                                        À convoquer</label
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <template
                                    v-if="
                                        p.convoked_at && results.results[p.id]
                                    "
                                >
                                    <td>
                                        <input
                                            v-model="
                                                results.results[p.id].absent
                                            "
                                            type="checkbox"
                                            class="size-4"
                                            :disabled="!can.results"
                                            :aria-label="`${p.full_name} absent`"
                                        />
                                    </td>
                                    <td>
                                        <input
                                            v-if="!autoScored"
                                            v-model="
                                                results.results[p.id].score
                                            "
                                            type="number"
                                            min="0"
                                            :max="test.max_score"
                                            step="0.25"
                                            class="champ w-24"
                                            :disabled="
                                                !can.results ||
                                                results.results[p.id].absent
                                            "
                                            :aria-label="`Note de ${p.full_name}`"
                                        />
                                        <span v-else
                                            >{{ p.score ?? '—'
                                            }}<span
                                                v-if="gridBased"
                                                class="block text-xs text-muted-foreground"
                                                >{{
                                                    p.interviewers
                                                }}
                                                membre(s)</span
                                            ></span
                                        >
                                        <span
                                            v-if="p.below_threshold"
                                            class="block text-xs font-medium text-red-800 dark:text-red-300"
                                            >Sous le seuil : non classable</span
                                        >
                                    </td>
                                    <td>
                                        <input
                                            v-model="
                                                results.results[p.id].comment
                                            "
                                            class="champ min-w-40"
                                            :disabled="!can.results"
                                            :aria-label="`Observation pour ${p.full_name}`"
                                        />
                                    </td>
                                </template>
                                <td
                                    v-else
                                    colspan="3"
                                    class="text-muted-foreground"
                                >
                                    Non convoqué
                                </td>
                            </tr>
                            <tr v-if="!participants.length">
                                <td
                                    colspan="6"
                                    class="py-4 text-center text-muted-foreground"
                                >
                                    Aucun candidat présélectionné.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button
                        v-if="can.convoke && toConvoke.length"
                        type="button"
                        class="btn-primaire"
                        @click="convoke"
                    >
                        Envoyer {{ toConvoke.length }} convocation(s)
                    </button>
                    <button
                        v-if="can.results && convoked.length"
                        type="submit"
                        class="btn-primaire"
                        :disabled="results.processing"
                    >
                        Enregistrer les notes et absences
                    </button>
                </div>
            </form>
        </section>
    </AvisPage>
</template>
