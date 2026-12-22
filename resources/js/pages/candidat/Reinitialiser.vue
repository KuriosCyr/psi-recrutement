<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import FormulaireCandidat from '@/components/app/FormulaireCandidat.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps<{ token: string; email: string }>();
const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});
</script>

<template>
    <PublicLayout title="Nouveau mot de passe">
        <FormulaireCandidat title="Choisir un nouveau mot de passe">
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="form.post('/candidat/reinitialiser')"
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
                        required
                    />
                </Champ>
                <Champ
                    id="password"
                    label="Nouveau mot de passe"
                    :error="form.errors.password"
                    required
                >
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        class="champ"
                        autocomplete="new-password"
                        required
                    />
                </Champ>
                <Champ
                    id="password_confirmation"
                    label="Confirmer le mot de passe"
                    required
                >
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        class="champ"
                        autocomplete="new-password"
                        required
                    />
                </Champ>
                <button
                    type="submit"
                    class="btn-primaire w-full"
                    :disabled="form.processing"
                >
                    Enregistrer
                </button>
            </form>
        </FormulaireCandidat>
    </PublicLayout>
</template>
