<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Page from '@/components/app/Page.vue';
import PilotageBlocs from '@/components/app/PilotageBlocs.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

defineProps<{
    pilotage: any | null;
    toValidate: any[] | null;
    myRequests: any[] | null;
    myCommittees: any[];
}>();
</script>

<template>
    <Page title="Tableau de bord">
        <template #actions
            ><Link
                v-if="pilotage"
                href="/interne/pilotage"
                class="btn-secondaire"
                >Pilotage détaillé</Link
            ></template
        >

        <section
            v-if="toValidate?.length"
            class="carte border-amber-300"
            aria-labelledby="a-valider"
        >
            <h2 id="a-valider" class="mb-2 font-semibold">
                Demandes de recrutement à valider ({{ toValidate.length }})
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="r in toValidate"
                    :key="r.id"
                    class="flex flex-wrap justify-between gap-2 py-1.5"
                >
                    <Link :href="`/interne/demandes/${r.id}`" class="lien">{{
                        r.title
                    }}</Link><span class="text-muted-foreground"
                        >{{ r.author }} · soumise le {{ r.submitted_at }}</span
                    >
                </li>
            </ul>
        </section>

        <section
            v-if="myCommittees.length"
            class="carte"
            aria-labelledby="mes-comites"
        >
            <h2 id="mes-comites" class="mb-2 font-semibold">
                Mes comités de recrutement
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="c in myCommittees"
                    :key="c.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-1.5"
                >
                    <span
                        ><Link
                            :href="`/interne/avis/${c.id}/evaluation`"
                            class="lien"
                            >{{ c.title }}</Link
                        >
                        <span class="text-muted-foreground"
                            >— {{ c.role }}</span
                        ></span
                    >
                    <span class="flex items-center gap-2">
                        <span
                            v-if="c.pending"
                            class="etiquette bg-amber-100 text-amber-900"
                            >{{ c.pending }} dossier(s) à noter</span
                        >
                        <StatutBadge
                            :value="c.status"
                            :label="c.status_label"
                        />
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="myRequests" class="carte" aria-labelledby="mes-demandes">
            <div class="mb-2 flex items-center justify-between">
                <h2 id="mes-demandes" class="font-semibold">
                    Mes demandes de recrutement
                </h2>
                <Link
                    href="/interne/demandes/create"
                    class="btn-primaire btn-petit"
                    >Nouvelle demande</Link
                >
            </div>
            <ul class="divide-y text-sm">
                <li
                    v-for="r in myRequests"
                    :key="r.id"
                    class="flex justify-between gap-2 py-1.5"
                >
                    <Link :href="`/interne/demandes/${r.id}`" class="lien">{{
                        r.title
                    }}</Link><StatutBadge
                        :value="r.status"
                        :label="r.status_label"
                    />
                </li>
                <li
                    v-if="!myRequests.length"
                    class="py-1.5 text-muted-foreground"
                >
                    Aucune demande pour le moment.
                </li>
            </ul>
        </section>

        <PilotageBlocs v-if="pilotage" :stats="pilotage" compact />

        <p
            v-if="
                !pilotage && !myRequests && !myCommittees.length && !toValidate
            "
            class="text-sm text-muted-foreground"
        >
            Bienvenue. Utilisez le menu pour accéder à vos fonctions.
        </p>
    </Page>
</template>
