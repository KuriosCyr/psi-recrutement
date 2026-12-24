<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AvisPage from '@/components/app/AvisPage.vue';
import Champ from '@/components/app/Champ.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    posting: any;
    genders: Option[];
    documentTypes: Option[];
}>();

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    gender: '',
    birth_date: '',
    city: '',
    nationality: 'Béninoise',
    motivation: '',
    source: 'email',
    source_note: '',
    files: [{ file: null as File | null, type: 'cv' }],
});
const err = (key: string) => (form.errors as Record<string, string>)[key];
const submit = () =>
    form
        .transform((d) => ({
            ...d,
            gender: d.gender || null,
            files: d.files.filter((f) => f.file),
        }))
        .post(`/interne/avis/${props.posting.id}/dossiers`, {
            forceFormData: true,
        });
</script>

<template>
    <AvisPage :posting="posting" current="dossiers" title="Saisie d'un dossier">
        <form class="max-w-3xl space-y-4" novalidate @submit.prevent="submit">
            <section class="carte space-y-4">
                <h2 class="font-semibold">Origine du dossier</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="source"
                        label="Reçu par"
                        :error="form.errors.source"
                        required
                    >
                        <select id="source" v-model="form.source" class="champ">
                            <option value="email">E-mail</option>
                            <option value="papier">
                                Papier (courrier, dépôt physique)
                            </option>
                        </select>
                    </Champ>
                    <Champ
                        id="source_note"
                        label="Précision"
                        hint="Exemple : reçu au secrétariat le 12/03, e-mail du 10/03."
                        :error="form.errors.source_note"
                    >
                        <input
                            id="source_note"
                            v-model="form.source_note"
                            type="text"
                            class="champ"
                        />
                    </Champ>
                </div>
            </section>
            <section class="carte space-y-4">
                <h2 class="font-semibold">Candidat</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="last_name"
                        label="Nom"
                        :error="form.errors.last_name"
                        required
                        ><input
                            id="last_name"
                            v-model="form.last_name"
                            class="champ"
                            required
                    /></Champ>
                    <Champ
                        id="first_name"
                        label="Prénom(s)"
                        :error="form.errors.first_name"
                        required
                        ><input
                            id="first_name"
                            v-model="form.first_name"
                            class="champ"
                            required
                    /></Champ>
                    <Champ
                        id="email"
                        label="Adresse e-mail"
                        :error="form.errors.email"
                        ><input
                            id="email"
                            v-model="form.email"
                            type="email"
                            class="champ"
                    /></Champ>
                    <Champ
                        id="phone"
                        label="Téléphone"
                        hint="E-mail ou téléphone : au moins l'un des deux."
                        :error="form.errors.phone"
                        ><input
                            id="phone"
                            v-model="form.phone"
                            type="tel"
                            class="champ"
                    /></Champ>
                    <Champ id="gender" label="Genre" :error="form.errors.gender"
                        ><select
                            id="gender"
                            v-model="form.gender"
                            class="champ"
                        >
                            <option value="">Non précisé</option>
                            <option
                                v-for="g in genders"
                                :key="g.value"
                                :value="g.value"
                            >
                                {{ g.label }}
                            </option>
                        </select></Champ
                    >
                    <Champ
                        id="birth_date"
                        label="Date de naissance"
                        :error="form.errors.birth_date"
                        ><input
                            id="birth_date"
                            v-model="form.birth_date"
                            type="date"
                            class="champ"
                    /></Champ>
                    <Champ id="city" label="Ville" :error="form.errors.city"
                        ><input id="city" v-model="form.city" class="champ"
                    /></Champ>
                    <Champ
                        id="nationality"
                        label="Nationalité"
                        :error="form.errors.nationality"
                        ><input
                            id="nationality"
                            v-model="form.nationality"
                            class="champ"
                    /></Champ>
                </div>
                <Champ
                    id="motivation"
                    label="Motivation ou remarques"
                    :error="form.errors.motivation"
                >
                    <textarea
                        id="motivation"
                        v-model="form.motivation"
                        rows="3"
                        class="champ"
                    />
                </Champ>
            </section>
            <section class="carte space-y-3">
                <h2 class="font-semibold">Pièces numérisées</h2>
                <div
                    v-for="(f, i) in form.files"
                    :key="i"
                    class="grid gap-2 sm:grid-cols-[12rem_1fr_auto] sm:items-start"
                >
                    <div>
                        <label :for="`type-${i}`" class="sr-only">Type</label
                        ><select
                            :id="`type-${i}`"
                            v-model="f.type"
                            class="champ"
                        >
                            <option
                                v-for="t in documentTypes"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label :for="`file-${i}`" class="sr-only"
                            >Fichier</label
                        >
                        <input
                            :id="`file-${i}`"
                            type="file"
                            class="champ"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            @change="
                                f.file =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                        />
                        <p
                            v-if="err(`files.${i}.file`)"
                            role="alert"
                            class="text-sm text-red-700 dark:text-red-300"
                        >
                            {{ err(`files.${i}.file`) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="form.files.splice(i, 1)"
                    >
                        Retirer
                    </button>
                </div>
                <button
                    type="button"
                    class="btn-secondaire"
                    @click="form.files.push({ file: null, type: 'diplome' })"
                >
                    Ajouter une pièce
                </button>
                <progress
                    v-if="form.progress"
                    :value="form.progress.percentage"
                    max="100"
                    class="w-full"
                >
                    {{ form.progress.percentage }} %
                </progress>
            </section>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Enregistrer le dossier
                </button>
                <Link
                    :href="`/interne/avis/${posting.id}/dossiers`"
                    class="btn-secondaire"
                    >Annuler</Link
                >
            </div>
        </form>
    </AvisPage>
</template>
