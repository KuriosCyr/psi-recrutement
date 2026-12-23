<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CandidatureCarte from '@/components/app/CandidatureCarte.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ application: any; name: string; withdrawUrl: string }>();
</script>

<template>
    <PublicLayout title="Suivi de ma candidature">
        <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
            Bonjour {{ name }}, voici le suivi de votre candidature
        </h1>
        <p class="text-sm text-neutral-600">
            Conservez l'e-mail de confirmation : il contient le lien vers cette
            page.
        </p>
        <CandidatureCarte
            :application="application"
            :withdraw-url="withdrawUrl"
        />
        <p
            class="rounded-2xl border border-[var(--psi-trait)] bg-white p-5 text-sm"
        >
            Pour postuler plus vite la prochaine fois, enregistrez votre profil
            et vos pièces une seule fois.
            <Link href="/candidat/inscription" class="lien"
                >Créer mon espace candidat</Link
            >
        </p>
    </PublicLayout>
</template>
