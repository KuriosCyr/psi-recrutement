<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import FormulaireCandidat from '@/components/app/FormulaireCandidat.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ status?: string }>();
const form = useForm({ email: '', password: '', remember: false });
const submit = () =>
    form.post('/candidat/connexion', {
        onFinish: () => form.reset('password'),
    });
</script>

<template>
    <PublicLayout title="Connexion candidat">
        <FormulaireCandidat title="Connexion à mon espace candidat">
            <p
                v-if="status"
                role="status"
                class="rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-900"
            >
                {{ status }}
            </p>
            <form class="space-y-4" novalidate @submit.prevent="submit">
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
                <Champ
                    id="password"
                    label="Mot de passe"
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
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.remember"
                        type="checkbox"
                        class="size-4"
                    />
                    Rester connecté sur cet appareil</label
                >
                <button
                    type="submit"
                    class="btn-primaire w-full"
                    :disabled="form.processing"
                >
                    Se connecter
                </button>
            </form>
            <p class="text-sm">
                <Link href="/candidat/mot-de-passe-oublie" class="lien"
                    >Mot de passe oublié ?</Link
                >
            </p>
            <p class="text-sm">
                Pas encore de compte ?
                <Link href="/candidat/inscription" class="lien"
                    >Créer mon espace candidat</Link
                >
            </p>
        </FormulaireCandidat>
    </PublicLayout>
</template>
