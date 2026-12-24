<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import DossierContenu from '@/components/app/DossierContenu.vue';
import Page from '@/components/app/Page.vue';

const props = defineProps<{
    posting: any;
    application: any;
    criteria: any[];
    canScore: boolean;
    nextId: number | null;
}>();

const form = useForm({
    scores: Object.fromEntries(
        props.criteria.map((c) => [
            c.id,
            { passed: c.passed, score: c.score, comment: c.comment ?? '' },
        ]),
    ) as Record<
        number,
        { passed: boolean | null; score: number | null; comment: string }
    >,
});
const err = (key: string) => (form.errors as Record<string, string>)[key];
const submit = () =>
    form.post(`/interne/evaluation/${props.application.id}`, {
        preserveScroll: true,
    });
</script>

<template>
    <Page
        :title="application.full_name"
        :subtitle="`${posting.title} — ${posting.reference}`"
        :breadcrumbs="[
            { title: 'Mes évaluations', href: '/interne/evaluations' },
            {
                title: posting.reference,
                href: `/interne/avis/${posting.id}/evaluation`,
            },
            { title: application.full_name, href: '#' },
        ]"
    >
        <template #actions>
            <Link
                :href="`/interne/avis/${posting.id}/evaluation`"
                class="btn-secondaire"
                >Retour à la liste</Link
            >
            <Link
                v-if="nextId"
                :href="`/interne/evaluation/${nextId}`"
                class="btn-secondaire"
                >Dossier suivant →</Link
            >
        </template>

        <DossierContenu :application="application" />

        <section class="carte space-y-4" aria-labelledby="grille">
            <h2 id="grille" class="font-semibold">Ma notation</h2>
            <p v-if="!canScore" class="rounded-md border bg-muted p-3 text-sm">
                Lecture seule : la notation est close pour ce dossier, ou vous
                siégez comme observateur.
            </p>
            <form class="space-y-4" novalidate @submit.prevent="submit">
                <fieldset
                    v-for="c in criteria"
                    :key="c.id"
                    class="space-y-2 rounded-md border p-3"
                    :disabled="!canScore"
                >
                    <legend class="px-1 text-sm font-semibold">
                        {{ c.label }}
                        <span class="font-normal text-muted-foreground">{{
                            c.type === 'note'
                                ? `— sur ${c.max_score}, poids ${c.weight}`
                                : '— critère éliminatoire'
                        }}</span>
                    </legend>
                    <p v-if="c.guidance" class="text-sm text-muted-foreground">
                        Consigne : {{ c.guidance }}
                    </p>
                    <div
                        v-if="c.type === 'eliminatoire'"
                        class="flex gap-4 text-sm"
                    >
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="form.scores[c.id].passed"
                                type="radio"
                                :value="true"
                                :name="`p-${c.id}`"
                            />
                            Oui, le critère est rempli</label
                        >
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="form.scores[c.id].passed"
                                type="radio"
                                :value="false"
                                :name="`p-${c.id}`"
                            />
                            Non</label
                        >
                    </div>
                    <div v-else class="max-w-40">
                        <label :for="`s-${c.id}`" class="text-sm"
                            >Note sur {{ c.max_score }}</label
                        >
                        <input
                            :id="`s-${c.id}`"
                            v-model="form.scores[c.id].score"
                            type="number"
                            min="0"
                            :max="c.max_score"
                            step="0.5"
                            class="champ"
                            inputmode="decimal"
                        />
                    </div>
                    <p
                        v-if="
                            err(`scores.${c.id}.passed`) ||
                            err(`scores.${c.id}.score`)
                        "
                        role="alert"
                        class="text-sm text-red-700 dark:text-red-300"
                    >
                        {{
                            err(`scores.${c.id}.passed`) ??
                            err(`scores.${c.id}.score`)
                        }}
                    </p>
                    <div>
                        <label :for="`cm-${c.id}`" class="text-sm"
                            >Commentaire (facultatif)</label
                        >
                        <input
                            :id="`cm-${c.id}`"
                            v-model="form.scores[c.id].comment"
                            class="champ"
                            maxlength="1000"
                        />
                    </div>
                </fieldset>
                <button
                    v-if="canScore"
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Enregistrer mes notes
                </button>
            </form>
        </section>
    </Page>
</template>
