<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Page from '@/components/app/Page.vue';

const props = defineProps<{
    posting: any;
    test: any;
    candidate: any;
    questions: any[];
    canScore: boolean;
    declared: boolean;
}>();
const form = useForm({
    scores: Object.fromEntries(
        props.questions.map((q) => [
            q.id,
            { score: q.score, comment: q.comment ?? '' },
        ]),
    ) as Record<number, { score: number | null; comment: string }>,
});
const err = (key: string) => (form.errors as Record<string, string>)[key];
const total = computed(() =>
    Object.values(form.scores).reduce(
        (sum, s) => sum + (Number(s.score) || 0),
        0,
    ),
);
const max = computed(() =>
    props.questions.reduce((sum, q) => sum + q.max_score, 0),
);
</script>

<template>
    <Page
        :title="`Entretien — ${candidate.full_name}`"
        :subtitle="`${test.title} · ${posting.title}`"
        :breadcrumbs="[
            { title: 'Mes évaluations', href: '/interne/evaluations' },
            {
                title: 'Entretiens',
                href: `/interne/avis/${posting.id}/entretiens`,
            },
            { title: candidate.full_name, href: '#' },
        ]"
    >
        <template #actions
            ><Link
                :href="`/interne/avis/${posting.id}/entretiens`"
                class="btn-secondaire"
                >Retour à la liste</Link
            ></template
        >
        <p
            v-if="!declared"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-500/30 dark:bg-amber-500/10"
        >
            Déclarez d'abord si vous connaissez ce candidat, depuis la liste des
            entretiens.
        </p>
        <form
            class="carte max-w-3xl space-y-4"
            novalidate
            @submit.prevent="
                form.post(
                    `/interne/epreuves/${test.id}/entretien/${candidate.id}`,
                    { preserveScroll: true },
                )
            "
        >
            <fieldset
                v-for="(q, i) in questions"
                :key="q.id"
                class="space-y-2 rounded-md border p-3"
                :disabled="!canScore"
            >
                <legend class="px-1 text-sm font-semibold">
                    {{ i + 1 }}. {{ q.label }}
                </legend>
                <div class="grid gap-2 sm:grid-cols-[8rem_1fr]">
                    <div>
                        <label :for="`s-${q.id}`" class="text-sm"
                            >Note sur {{ q.max_score }}</label
                        ><input
                            :id="`s-${q.id}`"
                            v-model="form.scores[q.id].score"
                            type="number"
                            min="0"
                            :max="q.max_score"
                            step="0.5"
                            class="champ"
                            inputmode="decimal"
                        />
                    </div>
                    <div>
                        <label :for="`c-${q.id}`" class="text-sm"
                            >Commentaire</label
                        ><input
                            :id="`c-${q.id}`"
                            v-model="form.scores[q.id].comment"
                            class="champ"
                        />
                    </div>
                </div>
                <p
                    v-if="err(`scores.${q.id}.score`)"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ err(`scores.${q.id}.score`) }}
                </p>
            </fieldset>
            <p class="text-sm font-medium" aria-live="polite">
                Mon total : {{ total }} / {{ max }}
            </p>
            <button
                v-if="canScore"
                type="submit"
                class="btn-primaire"
                :disabled="form.processing"
            >
                Enregistrer ma grille
            </button>
        </form>
    </Page>
</template>
