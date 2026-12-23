<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CandidatNav from '@/components/app/CandidatNav.vue';
import CandidatureCarte from '@/components/app/CandidatureCarte.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ applications: any[]; profileComplete: boolean }>();
</script>

<template>
    <PublicLayout title="Mes candidatures">
        <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
            Mon espace candidat
        </h1>
        <CandidatNav current="tableau" />
        <p
            v-if="!profileComplete"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
        >
            Complétez votre profil et ajoutez votre CV : vous postulerez ensuite
            en quelques secondes.
            <Link href="/candidat/profil" class="lien"
                >Compléter mon profil</Link
            >
        </p>
        <CandidatureCarte
            v-for="a in applications"
            :key="a.id"
            :application="a"
            :withdraw-url="`/candidat/candidatures/${a.id}/desistement`"
        />
        <div
            v-if="!applications.length"
            class="rounded-lg border border-dashed p-6 text-center text-sm text-neutral-600"
        >
            <p>Vous n'avez pas encore de candidature.</p>
            <Link href="/" class="btn-primaire mt-3"
                >Voir les avis ouverts</Link
            >
        </div>
    </PublicLayout>
</template>
