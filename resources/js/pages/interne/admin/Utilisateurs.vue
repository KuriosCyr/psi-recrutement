<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';
import Pagination from '@/components/app/Pagination.vue';

type Option = { value: string; label: string };
const props = defineProps<{
    users: any;
    roles: Option[];
    departments: { id: number; name: string }[];
    filters: { q?: string; role?: string };
}>();

const f = reactive({
    q: props.filters.q ?? '',
    role: props.filters.role ?? '',
});
const search = () =>
    router.get(
        '/interne/admin/utilisateurs',
        { q: f.q || undefined, role: f.role || undefined },
        { preserveState: true },
    );

const blank = {
    name: '',
    email: '',
    role: 'comite',
    department_id: null as number | null,
    job_title: '',
    is_active: true,
};
const form = useForm({ ...blank });
const editing = ref<number | null>(null);
const edit = (u: any) => {
    editing.value = u.id;
    Object.assign(form, {
        name: u.name,
        email: u.email,
        role: u.role,
        department_id: u.department_id,
        job_title: u.job_title ?? '',
        is_active: u.is_active,
    });
    form.clearErrors();
    document
        .getElementById('formulaire')
        ?.scrollIntoView({ behavior: 'smooth' });
};
const cancel = () => {
    editing.value = null;
    Object.assign(form, blank);
};
const submit = () => {
    const options = { preserveScroll: true, onSuccess: cancel };

    if (editing.value) {
        form.put(`/interne/admin/utilisateurs/${editing.value}`, options);
    } else {
        form.post('/interne/admin/utilisateurs', options);
    }
};
</script>

<template>
    <Page
        title="Utilisateurs et rôles"
        subtitle="Comptes du personnel. Les candidats ont un espace séparé et n'apparaissent pas ici."
    >
        <form
            id="formulaire"
            class="carte space-y-3"
            novalidate
            @submit.prevent="submit"
        >
            <h2 class="font-semibold">
                {{ editing ? 'Modifier le compte' : 'Créer un compte' }}
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Champ
                    id="name"
                    label="Nom complet"
                    :error="form.errors.name"
                    required
                    ><input
                        id="name"
                        v-model="form.name"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="email"
                    label="Adresse e-mail professionnelle"
                    :error="form.errors.email"
                    required
                    ><input
                        id="email"
                        v-model="form.email"
                        type="email"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="role"
                    label="Rôle"
                    :error="form.errors.role"
                    required
                >
                    <select id="role" v-model="form.role" class="champ">
                        <option
                            v-for="r in roles"
                            :key="r.value"
                            :value="r.value"
                        >
                            {{ r.label }}
                        </option>
                    </select>
                </Champ>
                <Champ
                    id="job_title"
                    label="Fonction"
                    :error="form.errors.job_title"
                    ><input
                        id="job_title"
                        v-model="form.job_title"
                        class="champ"
                /></Champ>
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
                <label class="flex items-center gap-2 self-end pb-2 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="size-4"
                    />
                    Compte actif</label
                >
            </div>
            <p v-if="!editing" class="text-xs text-muted-foreground">
                La personne reçoit un e-mail pour choisir son mot de passe. Elle
                peut aussi se connecter avec Microsoft si son adresse est celle
                de son compte Microsoft.
            </p>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    {{ editing ? 'Enregistrer' : 'Créer le compte' }}
                </button>
                <button
                    v-if="editing"
                    type="button"
                    class="btn-secondaire"
                    @click="cancel"
                >
                    Annuler
                </button>
            </div>
        </form>

        <form
            class="flex flex-wrap gap-2"
            role="search"
            @submit.prevent="search"
        >
            <label for="q" class="sr-only">Rechercher</label
            ><input
                id="q"
                v-model="f.q"
                type="search"
                class="champ max-w-xs"
                placeholder="Nom ou e-mail"
            />
            <label for="f-role" class="sr-only">Rôle</label>
            <select
                id="f-role"
                v-model="f.role"
                class="champ max-w-xs"
                @change="search"
            >
                <option value="">Tous les rôles</option>
                <option v-for="r in roles" :key="r.value" :value="r.value">
                    {{ r.label }}
                </option>
            </select>
            <button type="submit" class="btn-secondaire">Filtrer</button>
        </form>
        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Rôle</th>
                        <th>Fonction</th>
                        <th>Département</th>
                        <th>Dernière connexion</th>
                        <th>État</th>
                        <th><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td class="min-w-56">
                            <span class="font-semibold">{{
                                u.name
                            }}</span><br /><span
                                class="text-xs whitespace-nowrap text-muted-foreground"
                                >{{ u.email
                                }}<template v-if="u.microsoft">
                                    · Microsoft lié</template
                                ></span
                            >
                        </td>
                        <td>{{ u.role_label }}</td>
                        <td>{{ u.job_title ?? '—' }}</td>
                        <td>{{ u.department ?? '—' }}</td>
                        <td>{{ u.last_login_at ?? 'Jamais' }}</td>
                        <td>
                            <span
                                class="etiquette"
                                :class="
                                    u.is_active
                                        ? 'bg-green-100 text-green-900 dark:bg-lime-500/15 dark:text-lime-200'
                                        : 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200'
                                "
                                >{{ u.is_active ? 'Actif' : 'Désactivé' }}</span
                            >
                        </td>
                        <td>
                            <button
                                type="button"
                                class="btn-secondaire btn-petit"
                                @click="edit(u)"
                            >
                                Modifier
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="users.links" />
    </Page>
</template>
