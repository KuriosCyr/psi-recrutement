<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Pagination from '@/components/app/Pagination.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    postings: any;
    filters: Record<string, string>;
    options: {
        types: Option[];
        contracts: Option[];
        locations: string[];
        departments: { id: number; name: string }[];
        allDepartments: { id: number; name: string }[];
    };
}>();

const f = reactive({
    q: props.filters.q ?? '',
    type: props.filters.type ?? '',
    contrat: props.filters.contrat ?? '',
    lieu: props.filters.lieu ?? '',
    departement: props.filters.departement ?? '',
});
const search = () =>
    router.get(
        '/',
        Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true },
    );
const reset = () => {
    Object.assign(f, {
        q: '',
        type: '',
        contrat: '',
        lieu: '',
        departement: '',
    });
    search();
};

/** « Stage · Stage · Parakou » devient « Stage · Parakou ». */
const meta = (p: any) =>
    [p.type, p.contract !== p.type ? p.contract : null, p.location]
        .filter(Boolean)
        .join(' · ');

const setType = (value: string) => {
    f.type = value;
    search();
};
const hasFilters = computed(() =>
    Object.entries(f).some(([k, v]) => k !== 'type' && v !== ''),
);

const candidate = (usePage().props.auth as any)?.candidate;
const alert = useForm({
    email: candidate?.email ?? '',
    posting_type: '',
    department_id: '',
    site_web: '',
});
const subscribe = () =>
    alert
        .transform((d) => ({
            ...d,
            posting_type: d.posting_type || null,
            department_id: d.department_id || null,
        }))
        .post('/alertes', { preserveScroll: true });
</script>

<template>
    <PublicLayout title="Avis de recrutement">
        <section
            class="flex flex-wrap items-end gap-x-12 gap-y-8 pt-2 pb-4 sm:pt-6"
        >
            <div class="min-w-0 flex-[1_1_30rem] space-y-5">
                <p
                    class="apparition text-sm font-semibold tracking-[0.14em] text-[var(--psi-ocre)] uppercase"
                >
                    Avis de recrutement · PSI Bénin
                </p>
                <h1
                    class="apparition text-4xl leading-[1.05] font-semibold [--delai:100ms] sm:text-6xl"
                >
                    Des métiers qui comptent pour la santé des familles.
                </h1>
                <p
                    class="apparition max-w-xl text-lg leading-relaxed text-neutral-700 [--delai:200ms]"
                >
                    Offres d'emploi, appels à consultants et stages ouverts chez
                    PSI Bénin. Postulez en ligne : c'est gratuit, et vous suivez
                    votre dossier à chaque étape.
                </p>
            </div>

            <form
                class="apparition flex min-w-0 flex-[1_1_20rem] flex-col gap-3 rounded-2xl border border-[var(--psi-trait)] bg-white p-6 [--delai:300ms]"
                role="search"
                aria-label="Rechercher un avis"
                @submit.prevent="search"
            >
                <label for="q" class="text-sm font-semibold text-neutral-800"
                    >Que cherchez-vous ?</label
                >
                <input
                    id="q"
                    v-model="f.q"
                    type="search"
                    class="champ"
                    placeholder="Poste, mot-clé, référence…"
                />
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="contrat" class="sr-only"
                            >Type de contrat</label
                        >
                        <select
                            id="contrat"
                            v-model="f.contrat"
                            class="champ"
                            @change="search"
                        >
                            <option value="">Tous les contrats</option>
                            <option
                                v-for="o in options.contracts"
                                :key="o.value"
                                :value="o.value"
                            >
                                {{ o.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="lieu" class="sr-only">Lieu</label>
                        <select
                            id="lieu"
                            v-model="f.lieu"
                            class="champ"
                            @change="search"
                        >
                            <option value="">Tous les lieux</option>
                            <option
                                v-for="l in options.locations"
                                :key="l"
                                :value="l"
                            >
                                {{ l }}
                            </option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label for="departement" class="sr-only"
                            >Département</label
                        >
                        <select
                            id="departement"
                            v-model="f.departement"
                            class="champ"
                            @change="search"
                        >
                            <option value="">Tous les départements</option>
                            <option
                                v-for="d in options.departments"
                                :key="d.id"
                                :value="d.id"
                            >
                                {{ d.name }}
                            </option>
                        </select>
                    </div>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="btn-primaire flex-1">
                        Voir les avis
                    </button>
                    <button
                        v-if="hasFilters || f.type"
                        type="button"
                        class="btn-secondaire"
                        @click="reset"
                    >
                        Effacer
                    </button>
                </div>
            </form>
        </section>

        <section aria-labelledby="liste-titre" class="space-y-2">
            <h2 id="liste-titre" class="sr-only">Avis ouverts</h2>
            <div
                class="flex flex-wrap gap-x-7 border-b border-[var(--psi-trait)] text-[15px] font-semibold"
                role="group"
                aria-label="Type d'avis"
            >
                <button
                    v-for="t in [
                        { value: '', label: 'Tous' },
                        ...options.types,
                    ]"
                    :key="t.value"
                    type="button"
                    :aria-pressed="f.type === t.value"
                    class="-mb-px cursor-pointer border-b-2 py-3.5 transition-colors duration-200 hover:border-[var(--psi-accent)] hover:text-[var(--psi-encre)]"
                    :class="
                        f.type === t.value
                            ? 'border-[var(--psi-encre)] text-[var(--psi-encre)]'
                            : 'border-transparent text-neutral-600'
                    "
                    @click="setType(t.value)"
                >
                    {{ t.label }}
                </button>
            </div>

            <p class="pt-2 text-sm text-neutral-600" aria-live="polite">
                {{ postings.total }} avis ouvert(s)<span v-if="postings.total"
                    >, du plus urgent au plus lointain. Le grand chiffre est la
                    date limite de candidature.</span
                >
            </p>

            <ul>
                <li
                    v-for="(p, i) in postings.data"
                    :key="p.slug"
                    class="ligne-avis apparition relative flex flex-wrap items-center gap-x-8 gap-y-3 px-2 py-7"
                    :style="{ '--delai': `${Math.min(i, 8) * 70}ms` }"
                >
                    <div
                        v-if="p.closes_day"
                        class="w-20 shrink-0 text-center sm:w-24"
                        aria-hidden="true"
                    >
                        <p
                            class="titre-serif text-4xl leading-none font-semibold text-[var(--psi-ocre)] sm:text-[2.75rem]"
                        >
                            {{ p.closes_day }}
                        </p>
                        <p
                            class="mt-1 text-xs font-semibold tracking-widest text-neutral-600 uppercase"
                        >
                            {{ p.closes_month }}
                        </p>
                    </div>
                    <div class="min-w-0 flex-[1_1_20rem] space-y-2">
                        <p
                            class="text-xs font-semibold tracking-[0.08em] text-[var(--psi-primaire)] uppercase"
                        >
                            {{ meta(p) }}
                        </p>
                        <h3
                            class="titre-serif text-2xl leading-snug font-semibold sm:text-[1.75rem]"
                        >
                            <Link
                                :href="`/avis/${p.slug}`"
                                class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-[var(--psi-ocre)]"
                                ><span class="ligne-avis-titre">{{
                                    p.title
                                }}</span></Link
                            >
                        </h3>
                        <p
                            v-if="p.summary"
                            class="text-base leading-relaxed text-neutral-700"
                        >
                            {{ p.summary }}
                        </p>
                        <p class="text-sm text-neutral-700">
                            <span v-if="p.closes_at"
                                >Date limite : {{ p.closes_at }}</span
                            >
                            <span
                                v-if="p.days_left !== null && p.days_left <= 5"
                                class="etiquette ml-2 !bg-[var(--psi-accent)] !text-[var(--psi-encre)]"
                            >
                                {{
                                    p.days_left === 0
                                        ? 'Dernier jour'
                                        : `Plus que ${p.days_left} jour(s)`
                                }}
                            </span>
                        </p>
                    </div>
                    <svg
                        class="ligne-avis-fleche hidden size-7 shrink-0 sm:block"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                </li>
            </ul>
            <p
                v-if="!postings.data.length"
                class="rounded-2xl border border-dashed border-[var(--psi-trait)] p-8 text-center text-neutral-700"
            >
                Aucun avis ne correspond à votre recherche pour le moment. Créez
                une alerte ci-dessous pour être prévenu.
            </p>
            <Pagination :links="postings.links" />
        </section>

        <section
            class="mt-10 flex flex-wrap items-center gap-8 rounded-[20px] bg-[var(--psi-accent)] p-7 sm:p-11"
            aria-labelledby="alerte-titre"
        >
            <div class="min-w-0 flex-[1_1_20rem] space-y-2">
                <h2
                    id="alerte-titre"
                    class="text-3xl leading-tight font-semibold sm:text-4xl"
                >
                    Soyez prévenu·e du prochain avis.
                </h2>
                <p class="text-base leading-relaxed text-[#2b241b]">
                    Un e-mail, seulement quand un avis qui vous correspond est
                    publié.
                </p>
            </div>
            <form
                class="grid min-w-0 flex-[1_1_24rem] gap-2 sm:grid-cols-2"
                novalidate
                @submit.prevent="subscribe"
            >
                <div class="sm:col-span-2">
                    <label for="alerte-email" class="sr-only"
                        >Votre adresse e-mail</label
                    >
                    <input
                        id="alerte-email"
                        v-model="alert.email"
                        type="email"
                        class="champ !border-2 !border-[var(--psi-encre)]"
                        placeholder="Votre adresse e-mail"
                        autocomplete="email"
                        required
                    />
                </div>
                <div>
                    <label for="alerte-type" class="sr-only">Catégorie</label>
                    <select
                        id="alerte-type"
                        v-model="alert.posting_type"
                        class="champ !border-[var(--psi-encre)]/40"
                    >
                        <option value="">Tous les types d'avis</option>
                        <option
                            v-for="o in options.types"
                            :key="o.value"
                            :value="o.value"
                        >
                            {{ o.label }}
                        </option>
                    </select>
                </div>
                <div>
                    <label for="alerte-dep" class="sr-only">Département</label>
                    <select
                        id="alerte-dep"
                        v-model="alert.department_id"
                        class="champ !border-[var(--psi-encre)]/40"
                    >
                        <option value="">Tous les départements</option>
                        <option
                            v-for="d in options.allDepartments"
                            :key="d.id"
                            :value="d.id"
                        >
                            {{ d.name }}
                        </option>
                    </select>
                </div>
                <div class="hidden" aria-hidden="true">
                    <input
                        v-model="alert.site_web"
                        type="text"
                        tabindex="-1"
                        autocomplete="off"
                    />
                </div>
                <p
                    v-if="alert.errors.email"
                    role="alert"
                    class="rounded-md bg-white px-3 py-2 text-sm font-medium text-red-800 sm:col-span-2"
                >
                    {{ alert.errors.email }}
                </p>
                <button
                    type="submit"
                    class="btn-primaire sm:col-span-2 sm:justify-self-start"
                    :disabled="alert.processing"
                >
                    Créer mon alerte
                </button>
            </form>
        </section>
    </PublicLayout>
</template>
