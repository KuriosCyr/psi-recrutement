<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AvisPage from '@/components/app/AvisPage.vue';
import Champ from '@/components/app/Champ.vue';

const props = defineProps<{
    posting: any;
    reports: any[];
    lastRecommendation: string | null;
    can: { generate: boolean; drh: boolean };
}>();
const form = useForm({ recommendation: props.lastRecommendation ?? '' });
const validation = useForm({ notify: true });
const validate = (r: any) => {
    if (
        !confirm(
            `Valider le rapport final (version ${r.version}) ? L'avis sera clôturé et plus aucune donnée ne pourra être modifiée.`,
        )
    ) {
        return;
    }

    validation.post(`/interne/rapports/${r.id}/valider`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <AvisPage :posting="posting" current="rapports" title="Rapport final">
        <section
            v-if="can.generate"
            class="carte space-y-3"
            aria-labelledby="generer"
        >
            <h2 id="generer" class="font-semibold">
                Générer le procès-verbal de recrutement
            </h2>
            <p class="text-sm text-muted-foreground">
                Le PV reprend automatiquement le poste, le comité, la
                chronologie, les statistiques, la méthode, les grilles et le
                classement complet. Chaque génération crée une nouvelle version
                et fige le classement à cet instant.
            </p>
            <form
                class="space-y-3"
                @submit.prevent="
                    form.post(`/interne/avis/${posting.id}/rapports`, {
                        preserveScroll: true,
                    })
                "
            >
                <Champ
                    id="recommendation"
                    label="Recommandation du comité"
                    :error="form.errors.recommendation"
                    required
                >
                    <textarea
                        id="recommendation"
                        v-model="form.recommendation"
                        rows="6"
                        class="champ"
                        required
                    />
                </Champ>
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Génération…'
                            : 'Générer une nouvelle version'
                    }}
                </button>
            </form>
        </section>
        <p
            v-else-if="posting.status !== 'termine'"
            class="rounded-md border bg-muted p-3 text-sm"
        >
            Le rapport final se génère à l'étape « Délibération », une fois les
            décisions saisies.
        </p>

        <section class="carte space-y-2" aria-labelledby="versions">
            <h2 id="versions" class="font-semibold">Versions</h2>
            <ul class="divide-y">
                <li
                    v-for="r in reports"
                    :key="r.id"
                    class="space-y-2 py-3 text-sm"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p>
                            <strong>Version {{ r.version }}</strong> — générée
                            le {{ r.generated_at }} par {{ r.generated_by }}
                            <span
                                v-if="r.validated_at"
                                class="etiquette ml-1 bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200"
                                >Validée par {{ r.validated_by }} le
                                {{ r.validated_at }}</span
                            >
                        </p>
                        <a
                            :href="`/interne/rapports/${r.id}/pdf`"
                            class="btn-secondaire btn-petit"
                            >Télécharger le PDF</a
                        >
                    </div>
                    <div
                        v-if="r.can_validate"
                        class="flex flex-wrap items-center gap-3 rounded-md border border-green-300 bg-green-50 p-3 dark:border-lime-500/30 dark:bg-lime-500/10"
                    >
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="validation.notify"
                                type="checkbox"
                                class="size-4"
                            />
                            Envoyer tout de suite les réponses aux candidats
                            (retenu, réserve, regret)</label
                        >
                        <button
                            type="button"
                            class="btn-primaire"
                            :disabled="validation.processing"
                            @click="validate(r)"
                        >
                            Valider ce rapport et clôturer l'avis
                        </button>
                    </div>
                </li>
                <li
                    v-if="!reports.length"
                    class="py-3 text-sm text-muted-foreground"
                >
                    Aucun rapport généré.
                </li>
            </ul>
            <p
                v-if="
                    reports.length &&
                    !can.drh &&
                    posting.status === 'deliberation'
                "
                class="text-sm text-muted-foreground"
            >
                La validation du rapport est réservée au DRH.
            </p>
        </section>
    </AvisPage>
</template>
