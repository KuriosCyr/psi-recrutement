<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Page from '@/components/app/Page.vue';
import PilotageBlocs from '@/components/app/PilotageBlocs.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

const props = defineProps<{
    health: { label: string; level: string; detail: string }[] | null;
    pilotage: any | null;
    toValidate: any[] | null;
    myRequests: any[] | null;
    myCommittees: any[];
}>();
const levels: Record<string, { label: string; tone: string }> = {
    ok: {
        label: 'OK',
        tone: 'bg-lime-100 text-lime-900 dark:bg-lime-500/15 dark:text-lime-200',
    },
    attention: {
        label: 'À voir',
        tone: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    },
    erreur: {
        label: 'Erreur',
        tone: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
    },
};

const user = computed(() => (usePage().props.auth as any).user);
const prenom = computed(() => String(user.value?.name ?? '').split(' ')[0]);
const aujourdhui = new Intl.DateTimeFormat('fr-FR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
}).format(new Date());
const aNoter = computed(() =>
    props.myCommittees.reduce((n, c) => n + (c.pending ?? 0), 0),
);
const alertes = computed(
    () => props.health?.filter((c) => c.level !== 'ok').length ?? 0,
);
const rien = computed(
    () =>
        !props.health &&
        !props.pilotage &&
        !props.myRequests &&
        !props.myCommittees.length &&
        !props.toValidate,
);
</script>

<template>
    <Page
        title="Tableau de bord"
        :heading="`Bonjour, ${prenom}`"
        :subtitle="`${user?.role_label ?? ''} · ${aujourdhui.charAt(0).toUpperCase()}${aujourdhui.slice(1)}`"
    >
        <template #actions>
            <Link
                v-if="myRequests"
                href="/interne/demandes/create"
                class="btn-primaire"
                >Nouvelle demande</Link
            >
            <Link
                v-if="pilotage"
                href="/interne/pilotage"
                class="btn-secondaire"
                >Pilotage détaillé</Link
            >
        </template>

        <div
            v-if="toValidate?.length || aNoter || alertes"
            class="flex flex-wrap gap-3"
            aria-label="À faire"
        >
            <a
                v-if="toValidate?.length"
                href="#a-valider"
                class="carte flex min-w-56 flex-1 items-center gap-4 !p-4 transition-colors hover:border-foreground/40"
            >
                <span
                    class="font-serif text-4xl leading-none font-semibold text-[var(--lien)]"
                    >{{ toValidate.length }}</span
                >
                <span class="text-sm font-medium"
                    >demande(s) de recrutement à valider</span
                >
            </a>
            <a
                v-if="aNoter"
                href="#mes-comites"
                class="carte flex min-w-56 flex-1 items-center gap-4 !p-4 transition-colors hover:border-foreground/40"
            >
                <span
                    class="font-serif text-4xl leading-none font-semibold text-[var(--lien)]"
                    >{{ aNoter }}</span
                >
                <span class="text-sm font-medium">dossier(s) à noter</span>
            </a>
            <a
                v-if="alertes"
                href="#etat"
                class="carte flex min-w-56 flex-1 items-center gap-4 !p-4 transition-colors hover:border-foreground/40"
            >
                <span
                    class="font-serif text-4xl leading-none font-semibold text-[var(--lien)]"
                    >{{ alertes }}</span
                >
                <span class="text-sm font-medium"
                    >point(s) à vérifier dans l'état du système</span
                >
            </a>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <section
                v-if="toValidate?.length"
                id="a-valider"
                class="carte scroll-mt-6"
                aria-labelledby="a-valider-titre"
            >
                <h2 id="a-valider-titre" class="mb-3 text-base font-semibold">
                    Demandes à valider
                </h2>
                <ul class="divide-y divide-border text-sm">
                    <li
                        v-for="r in toValidate"
                        :key="r.id"
                        class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3"
                    >
                        <Link
                            :href="`/interne/demandes/${r.id}`"
                            class="lien"
                            >{{ r.title }}</Link><span
                            class="text-muted-foreground"
                            >{{ r.author }} · soumise le
                            {{ r.submitted_at }}</span
                        >
                    </li>
                </ul>
            </section>

            <section
                v-if="myCommittees.length"
                id="mes-comites"
                class="carte scroll-mt-6"
                aria-labelledby="mes-comites-titre"
            >
                <h2 id="mes-comites-titre" class="mb-3 text-base font-semibold">
                    Mes comités de recrutement
                </h2>
                <ul class="divide-y divide-border text-sm">
                    <li
                        v-for="c in myCommittees"
                        :key="c.id"
                        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3"
                    >
                        <span class="min-w-0"
                            ><Link
                                :href="`/interne/avis/${c.id}/evaluation`"
                                class="lien"
                                >{{ c.title }}</Link
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                c.role
                            }}</span></span
                        >
                        <span class="flex items-center gap-2">
                            <span
                                v-if="c.pending"
                                class="etiquette !bg-[var(--psi-accent)] !text-[var(--psi-encre)]"
                                >{{ c.pending }} à noter</span
                            >
                            <StatutBadge
                                :value="c.status"
                                :label="c.status_label"
                            />
                        </span>
                    </li>
                </ul>
            </section>

            <section
                v-if="myRequests"
                class="carte"
                aria-labelledby="mes-demandes"
            >
                <h2 id="mes-demandes" class="mb-3 text-base font-semibold">
                    Mes demandes de recrutement
                </h2>
                <ul class="divide-y divide-border text-sm">
                    <li
                        v-for="r in myRequests"
                        :key="r.id"
                        class="flex items-center justify-between gap-3 py-3"
                    >
                        <Link
                            :href="`/interne/demandes/${r.id}`"
                            class="lien"
                            >{{ r.title }}</Link><StatutBadge
                            :value="r.status"
                            :label="r.status_label"
                        />
                    </li>
                    <li
                        v-if="!myRequests.length"
                        class="py-3 text-muted-foreground"
                    >
                        Aucune demande pour le moment.
                    </li>
                </ul>
            </section>

            <section
                v-if="health"
                id="etat"
                class="carte scroll-mt-6 xl:col-span-2"
                aria-labelledby="etat-titre"
            >
                <h2 id="etat-titre" class="mb-3 text-base font-semibold">
                    État du système
                </h2>
                <ul class="divide-y divide-border text-sm">
                    <li
                        v-for="c in health"
                        :key="c.label"
                        class="grid gap-1 py-3 sm:grid-cols-[13rem_5.5rem_1fr] sm:items-baseline"
                    >
                        <span class="font-medium">{{ c.label }}</span>
                        <span
                            ><span
                                class="etiquette"
                                :class="levels[c.level].tone"
                                >{{ levels[c.level].label }}</span
                            ></span
                        >
                        <span class="text-muted-foreground">{{
                            c.detail
                        }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <PilotageBlocs v-if="pilotage" :stats="pilotage" compact />

        <p v-if="rien" class="carte text-sm text-muted-foreground">
            Bienvenue. Utilisez le menu pour accéder à vos fonctions.
        </p>
    </Page>
</template>
