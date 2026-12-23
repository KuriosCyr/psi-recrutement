<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CandidatNav from '@/components/app/CandidatNav.vue';
import Champ from '@/components/app/Champ.vue';
import FileUploader from '@/components/app/FileUploader.vue';
import type { Uploaded } from '@/components/app/FileUploader.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    candidate: any;
    educations: any[];
    experiences: any[];
    languages: any[];
    documents: any[];
    options: { genders: Option[]; levels: Option[]; documentTypes: Option[] };
    upload: { maxMb: number; extensions: string[] };
}>();

const identity = useForm({
    ...props.candidate,
    gender: props.candidate.gender ?? '',
});
const education = useForm({ degree: '', field: '', institution: '', year: '' });
const experience = useForm({
    title: '',
    employer: '',
    start_date: '',
    end_date: '',
    description: '',
});
const language = useForm({ language: '', level: 'courant' });
const opts = { preserveScroll: true };
const remove = (section: string, id: number) =>
    confirm('Supprimer cette ligne ?') &&
    router.delete(`/candidat/profil/${section}/${id}`, opts);

const removeDocument = (id: number) =>
    confirm('Retirer ce document de votre profil ?') &&
    router.delete(`/candidat/profil/documents/${id}`, opts);

const docType = ref('cv');
const uploaded = ref<Uploaded | null>(null);
const addDocument = (file: Uploaded | null) => {
    if (!file) {
        return;
    }

    router.post(
        '/candidat/profil/documents',
        { token: file.token, type: docType.value },
        { ...opts, onFinish: () => (uploaded.value = null) },
    );
};
</script>

<template>
    <PublicLayout title="Mon profil">
        <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
            Mon espace candidat
        </h1>
        <CandidatNav current="profil" />

        <section
            class="space-y-4 rounded-lg border p-4"
            aria-labelledby="p-identite"
        >
            <h2 id="p-identite" class="font-semibold">
                Identité et coordonnées
            </h2>
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="identity.put('/candidat/profil', opts)"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="first_name"
                        label="Prénom(s)"
                        :error="identity.errors.first_name"
                        required
                        ><input
                            id="first_name"
                            v-model="identity.first_name"
                            class="champ"
                            autocomplete="given-name"
                            required
                    /></Champ>
                    <Champ
                        id="last_name"
                        label="Nom"
                        :error="identity.errors.last_name"
                        required
                        ><input
                            id="last_name"
                            v-model="identity.last_name"
                            class="champ"
                            autocomplete="family-name"
                            required
                    /></Champ>
                    <Champ
                        id="email"
                        label="Adresse e-mail"
                        hint="Sert d'identifiant, non modifiable ici."
                        ><input
                            id="email"
                            :value="candidate.email"
                            class="champ"
                            disabled
                    /></Champ>
                    <Champ
                        id="phone"
                        label="Téléphone"
                        :error="identity.errors.phone"
                        ><input
                            id="phone"
                            v-model="identity.phone"
                            type="tel"
                            class="champ"
                            autocomplete="tel"
                            inputmode="tel"
                    /></Champ>
                    <Champ
                        id="gender"
                        label="Genre"
                        hint="Facultatif. Sert uniquement aux statistiques d'égalité."
                        :error="identity.errors.gender"
                    >
                        <select
                            id="gender"
                            v-model="identity.gender"
                            class="champ"
                        >
                            <option value="">
                                Je ne souhaite pas répondre
                            </option>
                            <option
                                v-for="g in options.genders"
                                :key="g.value"
                                :value="g.value"
                            >
                                {{ g.label }}
                            </option>
                        </select>
                    </Champ>
                    <Champ
                        id="birth_date"
                        label="Date de naissance"
                        :error="identity.errors.birth_date"
                        ><input
                            id="birth_date"
                            v-model="identity.birth_date"
                            type="date"
                            class="champ"
                    /></Champ>
                    <Champ
                        id="nationality"
                        label="Nationalité"
                        :error="identity.errors.nationality"
                        ><input
                            id="nationality"
                            v-model="identity.nationality"
                            class="champ"
                    /></Champ>
                    <Champ id="city" label="Ville" :error="identity.errors.city"
                        ><input id="city" v-model="identity.city" class="champ"
                    /></Champ>
                </div>
                <Champ
                    id="address"
                    label="Adresse"
                    :error="identity.errors.address"
                    ><input
                        id="address"
                        v-model="identity.address"
                        class="champ"
                /></Champ>
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="identity.processing"
                >
                    Enregistrer
                </button>
            </form>
        </section>

        <section
            class="space-y-3 rounded-lg border p-4"
            aria-labelledby="p-docs"
        >
            <h2 id="p-docs" class="font-semibold">CV et pièces</h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="d in documents"
                    :key="d.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-2"
                >
                    <span
                        ><strong>{{ d.type_label }}</strong> —
                        <a
                            :href="`/candidat/profil/documents/${d.id}`"
                            class="lien"
                            >{{ d.name }}</a
                        >
                        <span class="text-neutral-600"
                            >(ajouté le {{ d.added_at }})</span
                        ></span
                    >
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="removeDocument(d.id)"
                    >
                        Retirer
                    </button>
                </li>
                <li v-if="!documents.length" class="py-2 text-neutral-600">
                    Aucun document pour l'instant.
                </li>
            </ul>
            <div class="grid gap-2 sm:grid-cols-[12rem_1fr]">
                <div>
                    <label for="doc-type" class="text-sm font-medium"
                        >Type de pièce</label
                    >
                    <select id="doc-type" v-model="docType" class="champ">
                        <option
                            v-for="t in options.documentTypes"
                            :key="t.value"
                            :value="t.value"
                        >
                            {{ t.label }}
                        </option>
                    </select>
                </div>
                <div>
                    <label for="doc-file" class="text-sm font-medium"
                        >Fichier ({{ upload.maxMb }} Mo max.)</label
                    >
                    <FileUploader
                        id="doc-file"
                        v-model="uploaded"
                        v-bind="upload"
                        @update:model-value="addDocument"
                    />
                </div>
            </div>
        </section>

        <section
            class="space-y-3 rounded-lg border p-4"
            aria-labelledby="p-diplomes"
        >
            <h2 id="p-diplomes" class="font-semibold">
                Diplômes et formations
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="e in educations"
                    :key="e.id"
                    class="flex items-center justify-between gap-2 py-2"
                >
                    <span
                        ><strong>{{ e.degree }}</strong
                        ><span v-if="e.field"> — {{ e.field }}</span
                        >, {{ e.institution
                        }}<span v-if="e.year"> ({{ e.year }})</span></span
                    >
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="remove('diplomes', e.id)"
                    >
                        Supprimer
                    </button>
                </li>
            </ul>
            <form
                class="grid gap-3 sm:grid-cols-2"
                novalidate
                @submit.prevent="
                    education.post('/candidat/profil/diplomes', {
                        ...opts,
                        onSuccess: () => education.reset(),
                    })
                "
            >
                <Champ
                    id="degree"
                    label="Diplôme"
                    :error="education.errors.degree"
                    required
                    ><input
                        id="degree"
                        v-model="education.degree"
                        class="champ"
                        placeholder="Master, Licence, BTS…"
                        required
                /></Champ>
                <Champ
                    id="field"
                    label="Spécialité"
                    :error="education.errors.field"
                    ><input id="field" v-model="education.field" class="champ"
                /></Champ>
                <Champ
                    id="institution"
                    label="Établissement"
                    :error="education.errors.institution"
                    required
                    ><input
                        id="institution"
                        v-model="education.institution"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="year"
                    label="Année d'obtention"
                    :error="education.errors.year"
                    ><input
                        id="year"
                        v-model="education.year"
                        type="number"
                        class="champ"
                        inputmode="numeric"
                /></Champ>
                <button
                    type="submit"
                    class="btn-secondaire sm:justify-self-start"
                    :disabled="education.processing"
                >
                    Ajouter ce diplôme
                </button>
            </form>
        </section>

        <section
            class="space-y-3 rounded-lg border p-4"
            aria-labelledby="p-exp"
        >
            <h2 id="p-exp" class="font-semibold">
                Expériences professionnelles
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="e in experiences"
                    :key="e.id"
                    class="flex items-start justify-between gap-2 py-2"
                >
                    <span
                        ><strong>{{ e.title }}</strong
                        >, {{ e.employer }} ({{ e.start_date }} –
                        {{ e.end_date ?? "aujourd'hui" }})<br /><span
                            class="whitespace-pre-line text-neutral-600"
                            >{{ e.description }}</span
                        ></span
                    >
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="remove('experiences', e.id)"
                    >
                        Supprimer
                    </button>
                </li>
            </ul>
            <form
                class="grid gap-3 sm:grid-cols-2"
                novalidate
                @submit.prevent="
                    experience.post('/candidat/profil/experiences', {
                        ...opts,
                        onSuccess: () => experience.reset(),
                    })
                "
            >
                <Champ
                    id="x-title"
                    label="Poste occupé"
                    :error="experience.errors.title"
                    required
                    ><input
                        id="x-title"
                        v-model="experience.title"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="x-employer"
                    label="Employeur"
                    :error="experience.errors.employer"
                    required
                    ><input
                        id="x-employer"
                        v-model="experience.employer"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="x-start"
                    label="Date de début"
                    :error="experience.errors.start_date"
                    required
                    ><input
                        id="x-start"
                        v-model="experience.start_date"
                        type="date"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="x-end"
                    label="Date de fin"
                    hint="Laissez vide si le poste est en cours."
                    :error="experience.errors.end_date"
                    ><input
                        id="x-end"
                        v-model="experience.end_date"
                        type="date"
                        class="champ"
                /></Champ>
                <div class="sm:col-span-2">
                    <Champ
                        id="x-desc"
                        label="Principales missions"
                        :error="experience.errors.description"
                    >
                        <textarea
                            id="x-desc"
                            v-model="experience.description"
                            rows="3"
                            class="champ"
                        />
                    </Champ>
                </div>
                <button
                    type="submit"
                    class="btn-secondaire sm:justify-self-start"
                    :disabled="experience.processing"
                >
                    Ajouter cette expérience
                </button>
            </form>
        </section>

        <section
            class="space-y-3 rounded-lg border p-4"
            aria-labelledby="p-langues"
        >
            <h2 id="p-langues" class="font-semibold">Langues</h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="l in languages"
                    :key="l.id"
                    class="flex items-center justify-between gap-2 py-2"
                >
                    <span
                        ><strong>{{ l.language }}</strong> — {{ l.level }}</span
                    >
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="remove('langues', l.id)"
                    >
                        Supprimer
                    </button>
                </li>
            </ul>
            <form
                class="grid gap-3 sm:grid-cols-3"
                novalidate
                @submit.prevent="
                    language.post('/candidat/profil/langues', {
                        ...opts,
                        onSuccess: () => language.reset(),
                    })
                "
            >
                <Champ
                    id="l-lang"
                    label="Langue"
                    :error="language.errors.language"
                    required
                    ><input
                        id="l-lang"
                        v-model="language.language"
                        class="champ"
                        placeholder="Français, Fon, Anglais…"
                        required
                /></Champ>
                <Champ
                    id="l-level"
                    label="Niveau"
                    :error="language.errors.level"
                    required
                >
                    <select id="l-level" v-model="language.level" class="champ">
                        <option
                            v-for="o in options.levels"
                            :key="o.value"
                            :value="o.value"
                        >
                            {{ o.label }}
                        </option>
                    </select>
                </Champ>
                <button
                    type="submit"
                    class="btn-secondaire self-end"
                    :disabled="language.processing"
                >
                    Ajouter
                </button>
            </form>
        </section>
    </PublicLayout>
</template>
