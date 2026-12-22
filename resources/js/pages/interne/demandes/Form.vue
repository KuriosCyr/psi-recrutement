<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';

const props = defineProps<{
    request?: any;
    contracts: { value: string; label: string }[];
    departments: { id: number; name: string }[];
}>();

const form = useForm({
    title: props.request?.title ?? '',
    department_id: props.request?.department_id ?? null,
    justification: props.request?.justification ?? '',
    budget_line: props.request?.budget_line ?? '',
    contract_type: props.request?.contract_type ?? 'cdd',
    positions_count: props.request?.positions_count ?? 1,
    desired_start_date: props.request?.desired_start_date ?? '',
    location: props.request?.location ?? 'Cotonou',
    tor: null as File | null,
});

const submit = () =>
    props.request
        ? form
              .transform((d) => ({ ...d, _method: 'put' }))
              .post(`/interne/demandes/${props.request.id}`, {
                  forceFormData: true,
              })
        : form.post('/interne/demandes', { forceFormData: true });
</script>

<template>
    <Page
        :title="
            request ? 'Modifier la demande' : 'Nouvelle demande de recrutement'
        "
        :breadcrumbs="[
            { title: 'Demandes de recrutement', href: '/interne/demandes' },
            { title: request ? 'Modifier' : 'Nouvelle', href: '#' },
        ]"
    >
        <form class="max-w-3xl space-y-4" novalidate @submit.prevent="submit">
            <Champ
                id="title"
                label="Intitulé du poste"
                :error="form.errors.title"
                required
            >
                <input
                    id="title"
                    v-model="form.title"
                    type="text"
                    class="champ"
                    required
                />
            </Champ>
            <div class="grid gap-4 sm:grid-cols-2">
                <Champ
                    id="department_id"
                    label="Département"
                    :error="form.errors.department_id"
                >
                    <select
                        id="department_id"
                        v-model="form.department_id"
                        class="champ"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="d in departments"
                            :key="d.id"
                            :value="d.id"
                        >
                            {{ d.name }}
                        </option>
                    </select>
                </Champ>
                <Champ
                    id="location"
                    label="Lieu d'affectation"
                    :error="form.errors.location"
                >
                    <input
                        id="location"
                        v-model="form.location"
                        type="text"
                        class="champ"
                    />
                </Champ>
                <Champ
                    id="contract_type"
                    label="Type de contrat"
                    :error="form.errors.contract_type"
                    required
                >
                    <select
                        id="contract_type"
                        v-model="form.contract_type"
                        class="champ"
                    >
                        <option
                            v-for="c in contracts"
                            :key="c.value"
                            :value="c.value"
                        >
                            {{ c.label }}
                        </option>
                    </select>
                </Champ>
                <Champ
                    id="positions_count"
                    label="Nombre de postes"
                    :error="form.errors.positions_count"
                    required
                >
                    <input
                        id="positions_count"
                        v-model="form.positions_count"
                        type="number"
                        min="1"
                        class="champ"
                        required
                    />
                </Champ>
                <Champ
                    id="budget_line"
                    label="Budget ou ligne budgétaire"
                    :error="form.errors.budget_line"
                    required
                >
                    <input
                        id="budget_line"
                        v-model="form.budget_line"
                        type="text"
                        class="champ"
                        required
                    />
                </Champ>
                <Champ
                    id="desired_start_date"
                    label="Date souhaitée de prise de fonction"
                    :error="form.errors.desired_start_date"
                >
                    <input
                        id="desired_start_date"
                        v-model="form.desired_start_date"
                        type="date"
                        class="champ"
                    />
                </Champ>
            </div>
            <Champ
                id="justification"
                label="Justification du besoin"
                :error="form.errors.justification"
                required
            >
                <textarea
                    id="justification"
                    v-model="form.justification"
                    rows="5"
                    class="champ"
                    required
                />
            </Champ>
            <Champ
                id="tor"
                label="Termes de référence (PDF ou Word, 10 Mo max.)"
                :hint="
                    request?.tor_name
                        ? `Fichier actuel : ${request.tor_name}. Choisissez un fichier pour le remplacer.`
                        : undefined
                "
                :error="form.errors.tor"
            >
                <input
                    id="tor"
                    type="file"
                    accept=".pdf,.doc,.docx"
                    class="champ"
                    @change="
                        form.tor =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
            </Champ>
            <progress
                v-if="form.progress"
                :value="form.progress.percentage"
                max="100"
                class="w-full"
            >
                {{ form.progress.percentage }} %
            </progress>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Enregistrer le brouillon
                </button>
                <Link
                    :href="
                        request
                            ? `/interne/demandes/${request.id}`
                            : '/interne/demandes'
                    "
                    class="btn-secondaire"
                    >Annuler</Link
                >
            </div>
        </form>
    </Page>
</template>
