<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

const props = defineProps<{
    request: any;
    ownDecision: boolean;
    can: { update: boolean; decide: boolean; convert: boolean };
}>();
const base = `/interne/demandes/${props.request.id}`;
const rejecting = ref(false);
const decision = useForm({ decision: 'validee', rejection_reason: '' });

const approve = () => {
    decision.decision = 'validee';
    decision.post(`${base}/decision`);
};
const reject = () => {
    decision.decision = 'rejetee';
    decision.post(`${base}/decision`);
};
</script>

<template>
    <Page
        :title="request.title"
        :breadcrumbs="[
            { title: 'Demandes de recrutement', href: '/interne/demandes' },
            { title: request.title, href: '#' },
        ]"
    >
        <template #actions>
            <StatutBadge
                :value="request.status"
                :label="request.status_label"
            />
            <Link
                v-if="can.update"
                :href="`${base}/edit`"
                class="btn-secondaire"
                >Modifier</Link
            >
            <button
                v-if="can.update"
                type="button"
                class="btn-primaire"
                @click="router.post(`${base}/soumettre`)"
            >
                Soumettre au DRH
            </button>
            <button
                v-if="can.convert"
                type="button"
                class="btn-primaire"
                @click="router.post(`${base}/avis`)"
            >
                Transformer en avis de recrutement
            </button>
        </template>

        <div
            v-if="request.status === 'rejetee'"
            role="alert"
            class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-500/30 dark:bg-red-500/10"
        >
            <strong>Demande rejetée</strong> par {{ request.decider }} le
            {{ request.decided_at }}. Motif : {{ request.rejection_reason }}
        </div>
        <div
            v-if="request.status === 'validee'"
            class="rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-lime-500/30 dark:bg-lime-500/10"
        >
            Demande validée par {{ request.decider }} le
            {{ request.decided_at }}.
            <template v-if="request.posting">
                Avis créé :
                <Link
                    v-if="request.posting.can_open"
                    :href="`/interne/avis/${request.posting.id}`"
                    class="lien"
                    >{{ request.posting.reference }}</Link><strong v-else>{{
                    request.posting.reference
                }}</strong>
            </template>
        </div>

        <dl class="carte grid max-w-3xl gap-3 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-muted-foreground">Demandeur</dt>
                <dd>{{ request.author }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Département</dt>
                <dd>{{ request.department ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Type de contrat</dt>
                <dd>{{ request.contract }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Nombre de postes</dt>
                <dd>{{ request.positions_count }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Budget / ligne budgétaire</dt>
                <dd>{{ request.budget_line }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    Prise de fonction souhaitée
                </dt>
                <dd>{{ request.desired_start_date ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Lieu</dt>
                <dd>{{ request.location ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Termes de référence</dt>
                <dd>
                    <a
                        v-if="request.has_tor"
                        :href="`${base}/tdr`"
                        class="lien"
                        >{{ request.tor_name }}</a><span v-else
                        >Non joints</span
                    >
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-muted-foreground">Justification</dt>
                <dd class="whitespace-pre-line">{{ request.justification }}</dd>
            </div>
        </dl>

        <p
            v-if="ownDecision"
            class="max-w-3xl rounded-md border bg-muted p-3 text-sm"
        >
            Vous êtes l'auteur de cette demande : un autre DRH doit la valider.
        </p>
        <section
            v-if="can.decide"
            class="carte max-w-3xl space-y-3"
            aria-labelledby="decision"
        >
            <h2 id="decision" class="font-semibold">Décision du DRH</h2>
            <div v-if="!rejecting" class="flex gap-2">
                <button
                    type="button"
                    class="btn-primaire"
                    :disabled="decision.processing"
                    @click="approve"
                >
                    Valider la demande
                </button>
                <button
                    type="button"
                    class="btn-secondaire"
                    @click="rejecting = true"
                >
                    Rejeter…
                </button>
            </div>
            <form v-else class="space-y-3" @submit.prevent="reject">
                <Champ
                    id="rejection_reason"
                    label="Motif du rejet"
                    :error="decision.errors.rejection_reason"
                    required
                >
                    <textarea
                        id="rejection_reason"
                        v-model="decision.rejection_reason"
                        rows="3"
                        class="champ"
                        required
                    />
                </Champ>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="btn-danger"
                        :disabled="decision.processing"
                    >
                        Confirmer le rejet
                    </button>
                    <button
                        type="button"
                        class="btn-secondaire"
                        @click="rejecting = false"
                    >
                        Annuler
                    </button>
                </div>
            </form>
        </section>
    </Page>
</template>
