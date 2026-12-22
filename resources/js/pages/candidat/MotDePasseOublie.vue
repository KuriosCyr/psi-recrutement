<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import FormulaireCandidat from '@/components/app/FormulaireCandidat.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ status?: string }>();
const form = useForm({ email: '' });
</script>

<template>
    <PublicLayout title="Mot de passe oublié">
        <FormulaireCandidat
            title="Mot de passe oublié"
            intro="Indiquez votre adresse e-mail : vous recevrez un lien pour choisir un nouveau mot de passe."
        >
            <p
                v-if="status"
                role="status"
                class="rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-900"
            >
                {{ status }}
            </p>
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="form.post('/candidat/mot-de-passe-oublie')"
            >
                <Champ
                    id="email"
                    label="Adresse e-mail"
                    :error="form.errors.email"
                    required
                >
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        class="champ"
                        autocomplete="email"
                        inputmode="email"
                        required
                    />
                </Champ>
                <button
                    type="submit"
                    class="btn-primaire w-full"
                    :disabled="form.processing"
                >
                    Recevoir le lien
                </button>
            </form>
            <p class="text-sm">
                <Link href="/candidat/connexion" class="lien"
                    >Retour à la connexion</Link
                >
            </p>
        </FormulaireCandidat>
    </PublicLayout>
</template>
