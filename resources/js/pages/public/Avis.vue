<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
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
        <div
            class="rounded-lg border-l-4 border-l-[var(--psi-accent)] bg-[var(--psi-fond-doux)] p-4"
        >
            <h1 class="text-xl font-semibold text-[var(--psi-primaire)]">
                Avis de recrutement
            </h1>
            <p class="mt-1 text-sm text-neutral-700">
                Offres d'emploi, appels à consultants et stages ouverts chez PSI
                Bénin.
            </p>
        </div>

        <form
            class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5"
            role="search"
            aria-label="Rechercher un avis"
            @submit.prevent="search"
        >
            <div class="sm:col-span-2 lg:col-span-5">
                <label for="q" class="sr-only">Mot-clé</label>
                <input
                    id="q"
                    v-model="f.q"
                    type="search"
                    class="champ"
                    placeholder="Rechercher un poste…"
                />
            </div>
            <div>
                <label for="type" class="sr-only">Type d'avis</label>
                <select
                    id="type"
                    v-model="f.type"
                    class="champ"
                    @change="search"
                >
                    <option value="">Tous les types</option>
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
                <label for="contrat" class="sr-only">Type de contrat</label>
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
                    <option v-for="l in options.locations" :key="l" :value="l">
                        {{ l }}
                    </option>
                </select>
            </div>
            <div>
                <label for="departement" class="sr-only">Département</label>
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
            <div class="flex gap-2">
                <button type="submit" class="btn-primaire flex-1">
                    Rechercher
                </button>
                <button type="button" class="btn-secondaire" @click="reset">
                    Effacer
                </button>
            </div>
        </form>

        <p class="text-sm text-neutral-600" aria-live="polite">
            {{ postings.total }} avis ouvert(s)
        </p>

        <ul class="space-y-3">
            <li
                v-for="(p, i) in postings.data"
                :key="p.slug"
                class="carte-lien apparition"
                :style="{ '--delai': `${Math.min(i, 8) * 60}ms` }"
            >
                <p class="text-xs text-neutral-600">
                    {{ p.type }} · {{ p.contract }} · {{ p.location }}
                </p>
                <h2 class="mt-1 text-lg font-semibold">
                    <Link
                        :href="`/avis/${p.slug}`"
                        class="text-[var(--psi-primaire)] hover:underline"
                        >{{ p.title }}</Link
                    >
                </h2>
                <p v-if="p.summary" class="mt-1 text-sm text-neutral-700">
                    {{ p.summary }}
                </p>
                <p class="mt-2 text-sm">
                    <span v-if="p.closes_at"
                        >Date limite : <strong>{{ p.closes_at }}</strong></span
                    >
                    <span
                        v-if="p.days_left !== null && p.days_left <= 5"
                        class="etiquette ml-2 bg-amber-100 text-amber-900"
                    >
                        {{
                            p.days_left === 0
                                ? 'Dernier jour'
                                : `Plus que ${p.days_left} jour(s)`
                        }}
                    </span>
                </p>
            </li>
        </ul>
        <p
            v-if="!postings.data.length"
            class="rounded-lg border border-dashed p-6 text-center text-sm text-neutral-600"
        >
            Aucun avis ne correspond à votre recherche pour le moment. Créez une
            alerte ci-dessous pour être prévenu.
        </p>
        <Pagination :links="postings.links" />

        <section class="rounded-lg border p-4" aria-labelledby="alerte-titre">
            <h2 id="alerte-titre" class="font-semibold">
                Recevoir les nouveaux avis par e-mail
            </h2>
            <form
                class="mt-3 grid gap-2 sm:grid-cols-4"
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
                        class="champ"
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
                        class="champ"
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
                        class="champ"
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
                    class="text-sm text-red-700 sm:col-span-4"
                >
                    {{ alert.errors.email }}
                </p>
                <button
                    type="submit"
                    class="btn-secondaire sm:col-span-4 sm:justify-self-start"
                    :disabled="alert.processing"
                >
                    Créer mon alerte
                </button>
            </form>
        </section>
    </PublicLayout>
</template>
