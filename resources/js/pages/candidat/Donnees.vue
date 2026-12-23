<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import CandidatNav from '@/components/app/CandidatNav.vue';
import Champ from '@/components/app/Champ.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ consent: { at: string | null; version: string | null } }>();
const form = useForm({ password: '' });
const destroy = () => {
    if (
        confirm(
            'Supprimer définitivement votre compte, votre profil et vos pièces ? Vos candidatures en cours seront retirées.',
        )
    ) {
        form.delete('/candidat/compte');
    }
};
</script>

<template>
    <PublicLayout title="Mes données">
        <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
            Mon espace candidat
        </h1>
        <CandidatNav current="donnees" />

        <section class="space-y-2 rounded-lg border p-4 text-sm">
            <h2 class="font-semibold">Mon consentement</h2>
            <p v-if="consent.at">
                Vous avez accepté le traitement de vos données pour le
                recrutement le {{ consent.at }} (version {{ consent.version }}).
            </p>
        </section>

        <section class="space-y-2 rounded-lg border p-4 text-sm">
            <h2 class="font-semibold">Télécharger mes données</h2>
            <p>
                Un fichier contenant votre profil, la liste de vos pièces et vos
                candidatures.
            </p>
            <a href="/candidat/donnees/export" class="btn-secondaire"
                >Télécharger mes données (JSON)</a
            >
        </section>

        <section class="space-y-3 rounded-lg border border-red-200 p-4 text-sm">
            <h2 class="font-semibold text-red-800">Supprimer mon compte</h2>
            <p>
                Votre profil et vos pièces sont effacés. Vos candidatures en
                cours sont retirées et rendues anonymes. Cette action est
                définitive.
            </p>
            <form class="max-w-sm space-y-3" @submit.prevent="destroy">
                <Champ
                    id="password"
                    label="Confirmez avec votre mot de passe"
                    :error="form.errors.password"
                    required
                >
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        class="champ"
                        autocomplete="current-password"
                        required
                    />
                </Champ>
                <button
                    type="submit"
                    class="btn-danger"
                    :disabled="form.processing"
                >
                    Supprimer mon compte
                </button>
            </form>
        </section>
    </PublicLayout>
</template>
