<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Page from '@/components/app/Page.vue';
import Pagination from '@/components/app/Pagination.vue';
import { libelleAction, libelleFamille } from '@/lib/audit';

const props = defineProps<{
    logs: any;
    families: string[];
    users: { id: number; name: string }[];
    filters: Record<string, string>;
}>();
const f = reactive({
    q: '',
    action: '',
    user_id: '',
    du: '',
    au: '',
    ...props.filters,
});
const isDrh = computed(() => (usePage().props.auth as any)?.user?.can?.drh);
const search = () =>
    router.get(
        '/interne/admin/audit',
        Object.fromEntries(
            Object.entries(f).filter(([, v]) => v !== '' && v !== null),
        ),
        { preserveState: true },
    );
const reset = () => {
    Object.assign(f, { q: '', action: '', user_id: '', du: '', au: '' });
    search();
};
</script>

<template>
    <Page
        title="Journal d'audit"
        subtitle="Qui a fait quoi, sur quoi, quand. Le journal ne peut pas être modifié depuis l'application."
    >
        <form
            class="grid gap-2 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,2fr)_repeat(2,minmax(11rem,1.3fr))_repeat(2,minmax(9.5rem,1fr))]"
            role="search"
            @submit.prevent="search"
        >
            <div class="sm:col-span-2 xl:col-span-1">
                <label for="q" class="sr-only">Rechercher</label
                ><input
                    id="q"
                    v-model="f.q"
                    type="search"
                    class="champ"
                    placeholder="Texte ou nom de l'acteur"
                />
            </div>
            <div>
                <label for="action" class="sr-only">Type d'action</label
                ><select
                    id="action"
                    v-model="f.action"
                    class="champ"
                    @change="search"
                >
                    <option value="">Toutes les actions</option>
                    <option v-for="a in families" :key="a" :value="a">
                        {{ libelleFamille(a) }}
                    </option>
                </select>
            </div>
            <div>
                <label for="user" class="sr-only">Utilisateur</label
                ><select
                    id="user"
                    v-model="f.user_id"
                    class="champ"
                    @change="search"
                >
                    <option value="">Tous les utilisateurs</option>
                    <option v-for="u in users" :key="u.id" :value="u.id">
                        {{ u.name }}
                    </option>
                </select>
            </div>
            <div>
                <label for="du" class="sr-only">Du</label
                ><input
                    id="du"
                    v-model="f.du"
                    type="date"
                    class="champ"
                    aria-label="Du"
                />
            </div>
            <div>
                <label for="au" class="sr-only">Au</label
                ><input
                    id="au"
                    v-model="f.au"
                    type="date"
                    class="champ"
                    aria-label="Au"
                />
            </div>
            <div class="flex gap-2 sm:col-span-2 xl:col-span-5">
                <button type="submit" class="btn-secondaire">Filtrer</button
                ><button type="button" class="btn-secondaire" @click="reset">
                    Effacer
                </button>
            </div>
        </form>
        <p
            v-if="logs.data.some((l: any) => l.masked)"
            class="text-sm text-muted-foreground"
        >
            {{
                isDrh
                    ? "Le détail est masqué pour les avis en cours dont vous évaluez les candidats ou pour lesquels vous avez déclaré un conflit d'intérêts."
                    : 'Le détail des actions liées aux recrutements est réservé au DRH.'
            }}
        </p>
        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Acteur</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Détails</th>
                        <th>Adresse IP</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id">
                        <td class="whitespace-nowrap">{{ l.at }}</td>
                        <td>{{ l.actor }}</td>
                        <td class="min-w-52">
                            {{ libelleAction(l.action) }}
                            <code
                                class="block text-[11px] text-muted-foreground"
                                >{{ l.action }}</code
                            >
                        </td>
                        <td
                            v-if="l.masked"
                            class="text-muted-foreground italic"
                        >
                            Détail masqué
                        </td>
                        <td v-else>{{ l.description }}</td>
                        <td
                            class="max-w-xs text-xs break-words text-muted-foreground"
                        >
                            {{
                                l.properties ? JSON.stringify(l.properties) : ''
                            }}
                        </td>
                        <td class="text-xs">{{ l.ip }}</td>
                    </tr>
                    <tr v-if="!logs.data.length">
                        <td
                            colspan="6"
                            class="py-6 text-center text-muted-foreground"
                        >
                            Aucune entrée.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-sm text-muted-foreground">{{ logs.total }} entrée(s)</p>
        <Pagination :links="logs.links" />
    </Page>
</template>
