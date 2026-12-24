<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    reactive,
    ref,
    watch,
} from 'vue';
import Champ from '@/components/app/Champ.vue';
import FileUploader from '@/components/app/FileUploader.vue';
import type { Uploaded } from '@/components/app/FileUploader.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Option = { value: string; label: string };
type Question = {
    id: number;
    label: string;
    type: string;
    options: string[];
    required: boolean;
};
const props = defineProps<{
    posting: any;
    questions: Question[];
    profile: null | {
        full_name: string;
        email: string;
        phone: string | null;
        documents: {
            id: number;
            name: string;
            type: string;
            type_label: string;
        }[];
        already_applied: boolean;
    };
    upload: { maxMb: number; extensions: string[] };
    documentTypes: Option[];
    genders: Option[];
}>();

const url = `/avis/${props.posting.slug}/postuler`;
const storageKey = `candidature:${props.posting.slug}`;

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
    document_ids: (props.profile?.documents ?? [])
        .filter((d) => d.type === 'cv')
        .slice(0, 1)
        .map((d) => d.id),
    answers: {} as Record<number, string>,
    consent: false,
    site_web: '',
});
// Fichiers déjà envoyés (leur jeton reste valable 48 h) : conservés même si la page est rechargée.
const files = reactive({
    cv: null as Uploaded | null,
    extras: [] as { file: Uploaded | null; type: string }[],
    answers: {} as Record<number, Uploaded | null>,
});
const uploading = ref(0);
const offline = ref(false);
const err = (key: string) => (form.errors as Record<string, string>)[key];
const hasCv = computed(
    () =>
        files.cv !== null ||
        (props.profile?.documents ?? []).some(
            (d) => d.type === 'cv' && form.document_ids.includes(d.id),
        ),
);

// --- Brouillon local : rien n'est perdu si la connexion coupe ou si la page se recharge ---
onMounted(() => {
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey) ?? 'null');

        if (saved) {
            Object.assign(form, saved.form);
            Object.assign(files, saved.files);
        }
    } catch {
        /* brouillon illisible : on repart d'un formulaire vide */
    }
});
watch(
    [() => form.data(), files],
    () => {
        try {
            localStorage.setItem(
                storageKey,
                JSON.stringify({
                    form: { ...form.data(), consent: false, site_web: '' },
                    files,
                }),
            );
        } catch {
            /* stockage indisponible (navigation privée) */
        }
    },
    { deep: true },
);

// Coupure réseau pendant l'envoi : on prévient sans quitter la page.
const stop = router.on('exception', (event) => {
    event.preventDefault();
    offline.value = true;
});
onUnmounted(stop);

const submit = () => {
    offline.value = false;
    form.transform((data) => ({
        ...data,
        documents: [
            ...(files.cv ? [{ token: files.cv.token, type: 'cv' }] : []),
            ...files.extras
                .filter((e) => e.file)
                .map((e) => ({ token: e.file!.token, type: e.type })),
        ],
        answers: {
            ...data.answers,
            ...Object.fromEntries(
                Object.entries(files.answers)
                    .filter(([, f]) => f)
                    .map(([id, f]) => [id, f!.token]),
            ),
        },
    })).post(url, {
        preserveScroll: 'errors',
        onSuccess: () => localStorage.removeItem(storageKey),
        // Le résumé des erreurs n'existe qu'au rendu suivant : on attend qu'il soit affiché.
        onError: () =>
            nextTick(() => {
                const resume = document.getElementById('erreurs');
                resume?.scrollIntoView({ block: 'start' });
                resume?.focus({ preventScroll: true });
            }),
    });
};
</script>

<template>
    <PublicLayout :title="`Postuler — ${posting.title}`">
        <nav class="text-sm">
            <Link :href="`/avis/${posting.slug}`" class="lien"
                >← Retour à l'avis</Link
            >
        </nav>
        <header>
            <p class="text-xs text-neutral-600">
                {{ posting.type }} · Réf. {{ posting.reference }}
            </p>
            <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
                Postuler : {{ posting.title }}
            </h1>
        </header>

        <p
            v-if="profile?.already_applied"
            role="alert"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
        >
            Vous avez déjà postulé à cet avis.
            <Link href="/candidat" class="lien">Voir mes candidatures</Link>
        </p>

        <form v-else class="space-y-5" novalidate @submit.prevent="submit">
            <div
                v-if="form.hasErrors"
                id="erreurs"
                tabindex="-1"
                role="alert"
                class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900"
            >
                <p class="font-semibold">
                    Le formulaire contient des erreurs. Corrigez-les puis
                    renvoyez.
                </p>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="(m, k) in form.errors" :key="k">{{ m }}</li>
                </ul>
            </div>

            <!-- 1. Identité -->
            <section
                v-if="profile"
                class="rounded-lg border p-4 text-sm"
                aria-labelledby="s-identite"
            >
                <h2 id="s-identite" class="font-semibold">
                    1. Vos informations
                </h2>
                <p class="mt-1">
                    {{ profile.full_name }} · {{ profile.email
                    }}<span v-if="profile.phone"> · {{ profile.phone }}</span>
                </p>
                <p class="mt-1 text-neutral-600">
                    Votre profil (diplômes, expériences, langues) sera joint à
                    votre dossier.
                    <Link href="/candidat/profil" class="lien"
                        >Modifier mon profil</Link
                    >
                </p>
            </section>
            <section
                v-else
                class="space-y-4 rounded-lg border p-4"
                aria-labelledby="s-identite"
            >
                <h2 id="s-identite" class="font-semibold">
                    1. Vos informations
                </h2>
                <p class="text-sm text-neutral-600">
                    Pas besoin de compte pour postuler. Vous en avez un ?
                    <Link href="/candidat/connexion" class="lien"
                        >Connectez-vous</Link
                    >
                    pour réutiliser votre profil.
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Champ
                        id="first_name"
                        label="Prénom(s)"
                        :error="form.errors.first_name"
                        required
                        ><input
                            id="first_name"
                            v-model="form.first_name"
                            type="text"
                            class="champ"
                            autocomplete="given-name"
                            required
                    /></Champ>
                    <Champ
                        id="last_name"
                        label="Nom"
                        :error="form.errors.last_name"
                        required
                        ><input
                            id="last_name"
                            v-model="form.last_name"
                            type="text"
                            class="champ"
                            autocomplete="family-name"
                            required
                    /></Champ>
                    <Champ
                        id="email"
                        label="Adresse e-mail"
                        :error="form.errors.email"
                        required
                        ><input
                            id="email"
                            v-model="form.email"
                            type="email"
                            class="champ"
                            autocomplete="email"
                            inputmode="email"
                            required
                    /></Champ>
                    <Champ
                        id="phone"
                        label="Téléphone"
                        hint="Exemple : +229 01 97 00 00 00"
                        :error="form.errors.phone"
                        required
                        ><input
                            id="phone"
                            v-model="form.phone"
                            type="tel"
                            class="champ"
                            autocomplete="tel"
                            inputmode="tel"
                            required
                    /></Champ>
                    <Champ
                        id="city"
                        label="Ville de résidence"
                        :error="form.errors.city"
                        required
                        ><input
                            id="city"
                            v-model="form.city"
                            type="text"
                            class="champ"
                            autocomplete="address-level2"
                            required
                    /></Champ>
                    <Champ
                        id="nationality"
                        label="Nationalité"
                        :error="form.errors.nationality"
                        ><input
                            id="nationality"
                            v-model="form.nationality"
                            type="text"
                            class="champ"
                    /></Champ>
                    <Champ
                        id="gender"
                        label="Genre"
                        hint="Facultatif. Sert uniquement aux statistiques d'égalité."
                        :error="form.errors.gender"
                    >
                        <select id="gender" v-model="form.gender" class="champ">
                            <option value="">
                                Je ne souhaite pas répondre
                            </option>
                            <option
                                v-for="g in genders"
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
                        :error="form.errors.birth_date"
                        ><input
                            id="birth_date"
                            v-model="form.birth_date"
                            type="date"
                            class="champ"
                            autocomplete="bday"
                    /></Champ>
                </div>
            </section>

            <!-- 2. Pièces -->
            <section
                class="space-y-4 rounded-lg border p-4"
                aria-labelledby="s-pieces"
            >
                <h2 id="s-pieces" class="font-semibold">
                    2. Votre CV et vos pièces
                </h2>
                <p class="text-sm text-neutral-600">
                    Formats : {{ upload.extensions.join(', ').toUpperCase() }} ·
                    {{ upload.maxMb }} Mo au maximum par fichier.
                </p>
                <fieldset v-if="profile?.documents.length" class="space-y-1">
                    <legend class="text-sm font-medium">
                        Pièces de mon profil à joindre
                    </legend>
                    <label
                        v-for="d in profile.documents"
                        :key="d.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.document_ids"
                            type="checkbox"
                            :value="d.id"
                            class="size-4"
                        />
                        {{ d.type_label }} — {{ d.name }}
                    </label>
                </fieldset>
                <Champ
                    id="cv"
                    :label="
                        profile?.documents.length
                            ? 'Ou envoyer un nouveau CV'
                            : 'Votre CV'
                    "
                    :error="err('documents')"
                    :required="!profile?.documents.length"
                >
                    <FileUploader
                        id="cv"
                        v-model="files.cv"
                        v-bind="upload"
                        @busy="uploading += $event ? 1 : -1"
                    />
                </Champ>
                <div
                    v-for="(extra, i) in files.extras"
                    :key="i"
                    class="grid gap-2 rounded-md border p-3 sm:grid-cols-[12rem_1fr_auto] sm:items-start"
                >
                    <div>
                        <label :for="`extra-type-${i}`" class="sr-only"
                            >Type de pièce</label
                        >
                        <select
                            :id="`extra-type-${i}`"
                            v-model="extra.type"
                            class="champ"
                        >
                            <option
                                v-for="t in documentTypes.filter(
                                    (t) => t.value !== 'cv',
                                )"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                    </div>
                    <FileUploader
                        :id="`extra-${i}`"
                        v-model="extra.file"
                        v-bind="upload"
                        @busy="uploading += $event ? 1 : -1"
                    />
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="files.extras.splice(i, 1)"
                    >
                        Retirer
                    </button>
                </div>
                <button
                    v-if="files.extras.length < 6"
                    type="button"
                    class="btn-secondaire w-full whitespace-normal sm:w-auto"
                    @click="files.extras.push({ file: null, type: 'diplome' })"
                >
                    Ajouter une autre pièce (diplôme, lettre…)
                </button>
            </section>

            <!-- 3. Questions de l'avis -->
            <section
                v-if="questions.length"
                class="space-y-4 rounded-lg border p-4"
                aria-labelledby="s-questions"
            >
                <h2 id="s-questions" class="font-semibold">
                    3. Questions sur ce poste
                </h2>
                <Champ
                    v-for="q in questions"
                    :id="`q-${q.id}`"
                    :key="q.id"
                    :label="q.label"
                    :error="err(`answers.${q.id}`)"
                    :required="q.required"
                >
                    <textarea
                        v-if="q.type === 'texte'"
                        :id="`q-${q.id}`"
                        v-model="form.answers[q.id]"
                        rows="3"
                        class="champ"
                        :required="q.required"
                    />
                    <select
                        v-else-if="q.type === 'choix'"
                        :id="`q-${q.id}`"
                        v-model="form.answers[q.id]"
                        class="champ"
                        :required="q.required"
                    >
                        <option :value="undefined">— Choisir —</option>
                        <option v-for="o in q.options" :key="o" :value="o">
                            {{ o }}
                        </option>
                    </select>
                    <select
                        v-else-if="q.type === 'oui_non'"
                        :id="`q-${q.id}`"
                        v-model="form.answers[q.id]"
                        class="champ"
                        :required="q.required"
                    >
                        <option :value="undefined">— Choisir —</option>
                        <option value="oui">Oui</option>
                        <option value="non">Non</option>
                    </select>
                    <FileUploader
                        v-else
                        :id="`q-${q.id}`"
                        v-model="files.answers[q.id]"
                        v-bind="upload"
                        @busy="uploading += $event ? 1 : -1"
                    />
                </Champ>
            </section>

            <!-- 4. Motivation -->
            <section
                class="space-y-4 rounded-lg border p-4"
                aria-labelledby="s-motivation"
            >
                <h2 id="s-motivation" class="font-semibold">
                    {{ questions.length ? '4' : '3' }}. Votre motivation
                </h2>
                <Champ
                    id="motivation"
                    label="Quelques lignes sur votre motivation (facultatif)"
                    :error="form.errors.motivation"
                >
                    <textarea
                        id="motivation"
                        v-model="form.motivation"
                        rows="5"
                        maxlength="5000"
                        class="champ"
                    />
                </Champ>
            </section>

            <div class="hidden" aria-hidden="true">
                <label for="site_web">Ne pas remplir</label
                ><input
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
                    <span
                        >J'accepte que PSI Bénin enregistre et utilise ces
                        informations pour étudier ma candidature.
                        <Link href="/confidentialite" class="lien"
                            >En savoir plus</Link
                        ></span
                    >
                </label>
                <p
                    v-if="form.errors.consent"
                    role="alert"
                    class="mt-1 text-sm text-red-700"
                >
                    {{ form.errors.consent }}
                </p>
            </div>

            <p
                v-if="offline"
                role="alert"
                class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900"
            >
                La connexion a été interrompue : votre candidature n'est pas
                encore envoyée. Rien n'est perdu, appuyez de nouveau sur «
                Envoyer ma candidature ».
            </p>
            <p
                v-if="uploading > 0"
                class="text-sm text-neutral-600"
                aria-live="polite"
            >
                Un fichier est en cours d'envoi, patientez…
            </p>
            <p v-else-if="!hasCv" class="text-sm text-neutral-600">
                Joignez votre CV pour pouvoir envoyer.
            </p>

            <button
                type="submit"
                class="btn-primaire w-full py-3 text-base sm:w-auto"
                :disabled="form.processing || uploading > 0 || !hasCv"
            >
                {{
                    form.processing
                        ? 'Envoi en cours…'
                        : 'Envoyer ma candidature'
                }}
            </button>
            <p class="text-xs text-neutral-600">
                Votre saisie est conservée sur cet appareil tant que la
                candidature n'est pas envoyée.
            </p>
        </form>
    </PublicLayout>
</template>
