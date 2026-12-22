<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import FormulaireCandidat from '@/components/app/FormulaireCandidat.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    consent: false,
    site_web: '',
});
const submit = () =>
    form.post('/candidat/inscription', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <PublicLayout title="Créer mon espace candidat">
        <FormulaireCandidat
            title="Créer mon espace candidat"
            intro="Votre profil et vos pièces sont enregistrés une seule fois, puis réutilisés pour chaque candidature. Le compte est facultatif : vous pouvez aussi postuler sans compte."
        >
            <form class="space-y-4" novalidate @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="first_name"
                        label="Prénom(s)"
                        :error="form.errors.first_name"
                        required
                    >
                        <input
                            id="first_name"
                            v-model="form.first_name"
                            type="text"
                            class="champ"
                            autocomplete="given-name"
                            required
                        />
                    </Champ>
                    <Champ
                        id="last_name"
                        label="Nom"
                        :error="form.errors.last_name"
                        required
                    >
                        <input
                            id="last_name"
                            v-model="form.last_name"
                            type="text"
                            class="champ"
                            autocomplete="family-name"
                            required
                        />
                    </Champ>
                </div>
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
                    id="phone"
                    label="Téléphone"
                    hint="Exemple : +229 01 97 00 00 00"
                    :error="form.errors.phone"
                >
                    <input
                        id="phone"
                        v-model="form.phone"
                        type="tel"
                        class="champ"
                        autocomplete="tel"
                        inputmode="tel"
                    />
                </Champ>
                <Champ
                    id="password"
                    label="Mot de passe"
                    hint="8 caractères au minimum."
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
                <!-- Piège à robots : champ invisible pour les humains -->
                <div class="hidden" aria-hidden="true">
                    <label for="site_web">Ne pas remplir</label>
                    <input
                        id="site_web"
                        v-model="form.site_web"
                        type="text"
                        tabindex="-1"
                        autocomplete="off"
                    />
                </div>
                <div>
                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="form.consent"
                            type="checkbox"
                            class="mt-0.5 size-4"
                            required
                        />
                        <span>
                            J'accepte que PSI Bénin enregistre et utilise mes
                            données pour traiter mes candidatures.
                            <Link href="/confidentialite" class="lien"
                                >En savoir plus</Link
                            >
                        </span>
                    </label>
                    <p
                        v-if="form.errors.consent"
                        role="alert"
                        class="mt-1 text-sm text-red-700"
                    >
                        {{ form.errors.consent }}
                    </p>
                </div>
                <button
                    type="submit"
                    class="btn-primaire w-full"
                    :disabled="form.processing"
                >
                    Créer mon compte
                </button>
            </form>
            <p class="text-sm">
                Déjà inscrit ?
                <Link href="/candidat/connexion" class="lien"
                    >Me connecter</Link
                >
            </p>
        </FormulaireCandidat>
    </PublicLayout>
</template>
