<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import AvisPage from '@/components/app/AvisPage.vue';

const props = defineProps<{
    posting: any;
    counts: any;
    transitions: { value: string; label: string }[];
    needsDrh: boolean;
    can: { manage: boolean };
}>();
const base = `/interne/avis/${props.posting.id}`;

const actionLabels: Record<string, string> = {
    publie: "Publier l'avis",
    cloture: 'Clôturer la réception',
    preselection: 'Ouvrir la présélection',
    epreuves: 'Passer aux épreuves',
    deliberation: 'Passer à la délibération',
    annule: "Annuler l'avis",
};
const go = (status: string) => {
    if (
        status === 'annule' &&
        !confirm(
            'Annuler cet avis ? Cette action est définitive. Vous pourrez ensuite prévenir les candidats depuis la synthèse.',
        )
    ) {
        return;
    }

    router.post(`${base}/etape`, { status }, { preserveScroll: true });
};
</script>

<template>
    <AvisPage :posting="posting" current="fiche">
        <template #actions>
            <Link
                v-if="can.manage"
                :href="`${base}/edit`"
                class="btn-secondaire"
                >Modifier</Link
            >
        </template>

        <section
            v-if="can.manage && transitions.length"
            class="carte flex flex-wrap items-center gap-2"
            aria-label="Changer d'étape"
        >
            <span class="text-sm font-medium">Étape suivante :</span>
            <button
                v-for="t in transitions"
                :key="t.value"
                type="button"
                :class="
                    t.value === 'annule' ? 'btn-secondaire' : 'btn-primaire'
                "
                @click="go(t.value)"
            >
                {{ actionLabels[t.value] ?? t.label }}
            </button>
            <p v-if="needsDrh" class="w-full text-sm text-muted-foreground">
                Cet avis ne vient pas d'une demande de recrutement validée :
                seul le DRH peut le publier.
            </p>
            <p
                v-if="posting.status === 'deliberation'"
                class="w-full text-sm text-muted-foreground"
            >
                L'avis se termine par la validation du rapport final par le DRH
                (onglet « Rapport final »).
            </p>
        </section>
        <p v-if="posting.frozen" class="rounded-md border bg-muted p-3 text-sm">
            Cet avis est clos : ses données ne sont plus modifiables.
        </p>

        <div class="grid gap-4 lg:grid-cols-3">
            <dl class="carte grid gap-3 text-sm sm:grid-cols-2 lg:col-span-2">
                <div>
                    <dt class="text-muted-foreground">Type</dt>
                    <dd>{{ posting.type }} — {{ posting.contract }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Lieu</dt>
                    <dd>{{ posting.location }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Département</dt>
                    <dd>{{ posting.department ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Nombre de postes</dt>
                    <dd>{{ posting.positions_count }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Ouverture</dt>
                    <dd>{{ posting.opens_at ?? 'Dès publication' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Clôture</dt>
                    <dd>{{ posting.closes_at ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Page publique</dt>
                    <dd>
                        <a
                            v-if="posting.status !== 'brouillon'"
                            :href="posting.public_url"
                            target="_blank"
                            rel="noopener"
                            class="lien"
                            >Voir sur le portail</a
                        >
                        <span v-else>Non publiée</span>
                        <span
                            v-if="posting.is_open"
                            class="etiquette ml-2 bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200"
                            >Ouverte aux candidatures</span
                        >
                    </dd>
                </div>
                <div v-if="posting.request">
                    <dt class="text-muted-foreground">Demande d'origine</dt>
                    <dd>
                        <Link
                            :href="`/interne/demandes/${posting.request.id}`"
                            class="lien"
                            >{{ posting.request.title }}</Link
                        >
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-muted-foreground">Règles de calcul</dt>
                    <dd>
                        Présélection {{ posting.settings.poids_preselection }} %
                        + épreuves {{ posting.settings.poids_epreuves }} % ·
                        seuil de présélection
                        {{ posting.settings.seuil_preselection }}/100 · écart
                        signalé à partir de {{ posting.settings.seuil_ecart }} %
                        du barème
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-muted-foreground">Description</dt>
                    <dd class="whitespace-pre-line">
                        {{ posting.description }}
                    </dd>
                </div>
                <div v-if="posting.profile" class="sm:col-span-2">
                    <dt class="text-muted-foreground">Profil recherché</dt>
                    <dd class="whitespace-pre-line">{{ posting.profile }}</dd>
                </div>
            </dl>
            <div class="space-y-4">
                <section class="carte space-y-2 text-sm">
                    <h2 class="font-semibold">Dossiers ({{ counts.total }})</h2>
                    <ul>
                        <li
                            v-for="s in counts.by_status.filter(
                                (x: any) => x.n,
                            )"
                            :key="s.value"
                            class="flex justify-between border-b py-1 last:border-0"
                        >
                            <span>{{ s.label }}</span><span
                                class="font-medium"
                                >{{ s.n }}</span
                            >
                        </li>
                    </ul>
                    <Link :href="`${base}/dossiers`" class="lien"
                        >Voir les dossiers</Link
                    >
                </section>
                <section class="carte space-y-1 text-sm">
                    <h2 class="font-semibold">Préparation</h2>
                    <p>
                        {{ counts.committee }} membre(s) de comité ·
                        {{ counts.criteria }} critère(s) de présélection<span
                            v-if="posting.grid_locked"
                        >
                            (grille verrouillée)</span
                        >
                    </p>
                    <p>
                        {{ counts.tests }} épreuve(s) ·
                        {{ posting.questions_count }} question(s) spécifique(s)
                        · {{ counts.reports }} version(s) du rapport
                    </p>
                </section>
            </div>
        </div>
    </AvisPage>
</template>
