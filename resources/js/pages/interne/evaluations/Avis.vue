<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Page from '@/components/app/Page.vue';

const props = defineProps<{
    posting: any;
    role: string;
    canScore: boolean;
    criteriaCount: number;
    applications: any[];
}>();

const toDeclare = computed(() =>
    props.applications.filter((a) => a.evaluable && !a.declared),
);
const form = useForm({
    declarations: Object.fromEntries(
        props.applications
            .filter((a) => a.evaluable && !a.declared)
            .map((a) => [a.id, { has_conflict: null, comment: '' }]),
    ) as Record<number, { has_conflict: boolean | null; comment: string }>,
});
// Aucune réponse n'est cochée d'avance : une déclaration doit être un acte, pas un oubli.
const answered = computed(() =>
    toDeclare.value.filter(
        (a) => (form.declarations[a.id]?.has_conflict ?? null) !== null,
    ),
);
const declare = () =>
    form
        .transform((d) => ({
            declarations: Object.fromEntries(
                answered.value.map((a) => [a.id, d.declarations[a.id]]),
            ),
        }))
        .post(`/interne/avis/${props.posting.id}/evaluation/conflits`, {
            preserveScroll: true,
        });
const single = useForm({
    declarations: {} as Record<
        number,
        { has_conflict: boolean; comment: string }
    >,
});
const declareConflict = (a: any) => {
    const comment = prompt(
        `Vous déclarez connaître ${a.full_name}. Précisez le lien (facultatif) :`,
    );

    if (comment === null) {
        return;
    }

    single.declarations = { [a.id]: { has_conflict: true, comment } };
    single.post(`/interne/avis/${props.posting.id}/evaluation/conflits`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <Page
        :title="`Évaluation — ${posting.title}`"
        :subtitle="`${posting.reference} · vous êtes ${role.toLowerCase()}`"
        :breadcrumbs="[
            { title: 'Mes évaluations', href: '/interne/evaluations' },
            { title: posting.reference, href: '#' },
        ]"
    >
        <p class="rounded-md border bg-muted p-3 text-sm">
            Évaluation à l'aveugle : vous ne voyez que vos propres notes. Notez
            chaque dossier seul, sans concertation, à partir des consignes de la
            grille.
        </p>

        <section
            v-if="canScore && toDeclare.length"
            class="carte space-y-3"
            aria-labelledby="conflits"
        >
            <h2 id="conflits" class="font-semibold">
                1. Déclaration de conflit d'intérêts (obligatoire avant de
                noter)
            </h2>
            <p class="text-sm text-muted-foreground">
                Pour chaque candidat, indiquez si vous le connaissez (famille,
                ami, ancien collègue proche, lien d'affaires…). Si oui, vous ne
                pourrez pas le noter.
            </p>
            <form class="space-y-2" @submit.prevent="declare">
                <div
                    v-for="a in toDeclare"
                    :key="a.id"
                    class="grid gap-2 rounded-md border p-3 sm:grid-cols-[1fr_auto_1fr] sm:items-center"
                >
                    <p class="text-sm">
                        <strong>{{ a.full_name }}</strong><span
                            v-if="a.city"
                            class="text-muted-foreground"
                        >
                            — {{ a.city }}</span
                        >
                    </p>
                    <fieldset class="flex gap-4 text-sm">
                        <legend class="sr-only">
                            Connaissez-vous {{ a.full_name }} ?
                        </legend>
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="form.declarations[a.id].has_conflict"
                                type="radio"
                                :value="false"
                                :name="`c-${a.id}`"
                            />
                            Je ne le connais pas</label
                        >
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="form.declarations[a.id].has_conflict"
                                type="radio"
                                :value="true"
                                :name="`c-${a.id}`"
                            />
                            Je le connais</label
                        >
                    </fieldset>
                    <div v-if="form.declarations[a.id].has_conflict">
                        <label :for="`cm-${a.id}`" class="sr-only"
                            >Nature du lien</label
                        >
                        <input
                            :id="`cm-${a.id}`"
                            v-model="form.declarations[a.id].comment"
                            class="champ"
                            placeholder="Nature du lien (facultatif)"
                        />
                    </div>
                </div>
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing || !answered.length"
                >
                    Enregistrer mes déclarations ({{ answered.length }} sur
                    {{ toDeclare.length }})
                </button>
            </form>
        </section>

        <section class="carte space-y-2" aria-labelledby="dossiers">
            <h2 id="dossiers" class="font-semibold">
                {{ canScore ? '2. Dossiers à noter' : 'Dossiers' }}
            </h2>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead>
                        <tr>
                            <th>Candidat</th>
                            <th>Ma déclaration</th>
                            <th>Mes notes</th>
                            <th><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in applications" :key="a.id">
                            <td>
                                {{ a.full_name }}<br /><span
                                    class="text-xs text-muted-foreground"
                                    >{{ a.reference }}</span
                                >
                            </td>
                            <td>
                                <span
                                    v-if="a.has_conflict"
                                    class="etiquette bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200"
                                    >Conflit d'intérêts déclaré</span
                                >
                                <span
                                    v-else-if="a.declared"
                                    class="etiquette bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200"
                                    >Aucun lien</span
                                >
                                <span
                                    v-else
                                    class="etiquette bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200"
                                    >À déclarer</span
                                >
                            </td>
                            <td>
                                <span v-if="a.has_conflict">—</span>
                                <span
                                    v-else-if="
                                        a.scored >= criteriaCount &&
                                        criteriaCount
                                    "
                                    class="etiquette bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200"
                                    >Noté</span
                                >
                                <span v-else class="etiquette">{{
                                    a.evaluable ? 'À noter' : 'Non noté'
                                }}</span>
                            </td>
                            <td class="space-x-2 whitespace-nowrap">
                                <Link
                                    v-if="
                                        !a.has_conflict &&
                                        (a.declared || !canScore)
                                    "
                                    :href="`/interne/evaluation/${a.id}`"
                                    class="btn-secondaire btn-petit"
                                    >{{
                                        canScore && a.evaluable
                                            ? 'Ouvrir et noter'
                                            : 'Consulter'
                                    }}</Link
                                >
                                <button
                                    v-if="
                                        canScore &&
                                        a.evaluable &&
                                        a.declared &&
                                        !a.has_conflict
                                    "
                                    type="button"
                                    class="lien text-xs"
                                    @click="declareConflict(a)"
                                >
                                    Déclarer un conflit
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!applications.length">
                            <td
                                colspan="4"
                                class="py-4 text-center text-muted-foreground"
                            >
                                Aucun dossier à évaluer pour le moment.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </Page>
</template>
