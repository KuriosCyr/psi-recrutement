<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Page from '@/components/app/Page.vue';

const props = defineProps<{ posting: any; canScore: boolean; tests: any[] }>();
const form = useForm({
    declarations: {} as Record<
        number,
        { has_conflict: boolean; comment: string }
    >,
});
const declare = (candidate: any, hasConflict: boolean) => {
    if (
        hasConflict &&
        !confirm(
            `Vous déclarez connaître ${candidate.full_name} : vous ne pourrez pas le noter. Confirmer ?`,
        )
    ) {
        return;
    }

    form.declarations = {
        [candidate.id]: { has_conflict: hasConflict, comment: '' },
    };
    form.post(`/interne/avis/${props.posting.id}/evaluation/conflits`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <Page
        :title="`Entretiens — ${posting.title}`"
        :subtitle="posting.reference"
        :breadcrumbs="[
            { title: 'Mes évaluations', href: '/interne/evaluations' },
            { title: posting.reference, href: '#' },
        ]"
    >
        <p class="rounded-md border bg-muted p-3 text-sm">
            Chaque membre remplit sa grille seul. Vous ne voyez que vos propres
            notes ; la moyenne est calculée par la plateforme.
        </p>
        <section v-for="t in tests" :key="t.id" class="carte space-y-2">
            <h2 class="font-semibold">
                {{ t.title }}
                <span class="font-normal text-muted-foreground"
                    >— {{ t.scheduled_at ?? 'date à préciser' }}</span
                >
            </h2>
            <p v-if="!t.questions_count" class="text-sm text-muted-foreground">
                Aucune grille de questions : la note est saisie par le RH.
            </p>
            <table v-else class="tableau">
                <thead>
                    <tr>
                        <th>Candidat</th>
                        <th>Conflit d'intérêts</th>
                        <th>Ma grille</th>
                        <th><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in t.candidates" :key="c.id">
                        <td>
                            {{ c.full_name
                            }}<span v-if="c.absent" class="etiquette ml-1"
                                >Absent</span
                            >
                        </td>
                        <td>
                            <span
                                v-if="c.has_conflict"
                                class="etiquette bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200"
                                >Conflit déclaré</span
                            >
                            <span
                                v-else-if="c.declared"
                                class="etiquette bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200"
                                >Aucun lien</span
                            >
                            <span v-else-if="canScore" class="space-x-2">
                                <button
                                    type="button"
                                    class="btn-secondaire btn-petit"
                                    @click="declare(c, false)"
                                >
                                    Je ne le connais pas
                                </button>
                                <button
                                    type="button"
                                    class="btn-secondaire btn-petit"
                                    @click="declare(c, true)"
                                >
                                    Je le connais
                                </button>
                            </span>
                            <span v-else class="etiquette">Non déclaré</span>
                        </td>
                        <td>
                            <span
                                class="etiquette"
                                :class="
                                    c.scored
                                        ? 'bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200'
                                        : ''
                                "
                                >{{
                                    c.has_conflict
                                        ? '—'
                                        : c.scored
                                          ? 'Remplie'
                                          : 'À remplir'
                                }}</span
                            >
                        </td>
                        <td>
                            <Link
                                v-if="
                                    !c.has_conflict && c.declared && !c.absent
                                "
                                :href="`/interne/epreuves/${t.id}/entretien/${c.id}`"
                                class="btn-secondaire btn-petit"
                                >Ouvrir la grille</Link
                            >
                        </td>
                    </tr>
                    <tr v-if="!t.candidates.length">
                        <td
                            colspan="4"
                            class="py-3 text-center text-muted-foreground"
                        >
                            Aucun candidat convoqué.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <p v-if="!tests.length" class="text-sm text-muted-foreground">
            Aucun entretien n'est prévu pour cet avis.
        </p>
    </Page>
</template>
