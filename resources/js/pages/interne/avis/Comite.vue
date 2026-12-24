<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AvisPage from '@/components/app/AvisPage.vue';
import Champ from '@/components/app/Champ.vue';

type Option = { value: string; label: string };
type Criterion = {
    id?: number;
    label: string;
    guidance: string | null;
    type: string;
    max_score: number | null;
    weight: number | null;
};
const props = defineProps<{
    posting: any;
    members: any[];
    criteria: Criterion[];
    conflicts: any[];
    gridLocked: boolean;
    users: { id: number; name: string; job_title: string | null }[];
    roles: Option[];
    criterionTypes: Option[];
    can: { manage: boolean };
}>();

const base = `/interne/avis/${props.posting.id}`;
const member = useForm({ user_id: '' as number | '', role: 'membre' });
const grid = useForm({
    criteria: props.criteria.map((c) => ({ ...c })) as Criterion[],
});
const err = (key: string) => (grid.errors as Record<string, string>)[key];
const editable = props.can.manage && !props.gridLocked;

const removeMember = (id: number) =>
    confirm('Retirer ce membre du comité ?') &&
    router.delete(`${base}/comite/${id}`, { preserveScroll: true });
const lift = (id: number) => {
    const reason = prompt(
        "Motif de la levée du conflit d'intérêts (obligatoire) :",
    );

    if (reason) {
        router.post(
            `${base}/conflits/${id}/lever`,
            { reason },
            { preserveScroll: true },
        );
    }
};
</script>

<template>
    <AvisPage :posting="posting" current="comite" title="Comité et grille">
        <section class="carte space-y-3" aria-labelledby="comite">
            <h2 id="comite" class="font-semibold">Comité de recrutement</h2>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Fonction</th>
                            <th>Rôle au comité</th>
                            <th v-if="can.manage">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in members" :key="m.id">
                            <td>
                                {{ m.name }}<br /><span
                                    class="text-xs text-muted-foreground"
                                    >{{ m.email }}</span
                                >
                            </td>
                            <td>{{ m.job_title ?? '—' }}</td>
                            <td>{{ m.role_label }}</td>
                            <td v-if="can.manage">
                                <button
                                    type="button"
                                    class="btn-secondaire btn-petit"
                                    @click="removeMember(m.id)"
                                >
                                    Retirer
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!members.length">
                            <td
                                colspan="4"
                                class="py-4 text-center text-muted-foreground"
                            >
                                Aucun membre désigné.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form
                v-if="can.manage"
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="
                    member.post(`${base}/comite`, {
                        preserveScroll: true,
                        onSuccess: () => member.reset(),
                    })
                "
            >
                <div class="min-w-64 flex-1">
                    <Champ
                        id="user_id"
                        label="Ajouter un membre du personnel"
                        :error="member.errors.user_id"
                    >
                        <select
                            id="user_id"
                            v-model="member.user_id"
                            class="champ"
                            required
                        >
                            <option value="" disabled>Choisir…</option>
                            <option
                                v-for="u in users"
                                :key="u.id"
                                :value="u.id"
                            >
                                {{ u.name
                                }}<template v-if="u.job_title">
                                    — {{ u.job_title }}</template
                                >
                            </option>
                        </select>
                    </Champ>
                </div>
                <Champ id="role" label="Rôle" :error="member.errors.role">
                    <select id="role" v-model="member.role" class="champ">
                        <option
                            v-for="r in roles"
                            :key="r.value"
                            :value="r.value"
                        >
                            {{ r.label }}
                        </option>
                    </select>
                </Champ>
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="member.processing || !member.user_id"
                >
                    Ajouter
                </button>
            </form>
            <p class="text-xs text-muted-foreground">
                Un observateur consulte les dossiers mais ne note pas. Chaque
                membre ne voit que ses propres notes.
            </p>
        </section>

        <section class="carte space-y-3" aria-labelledby="grille">
            <h2 id="grille" class="font-semibold">Grille de présélection</h2>
            <p v-if="gridLocked" class="rounded-md border bg-muted p-3 text-sm">
                La grille est verrouillée : une première note a été saisie. Elle
                ne peut plus être modifiée.
            </p>
            <form
                class="space-y-3"
                novalidate
                @submit.prevent="
                    grid.put(`${base}/grille`, { preserveScroll: true })
                "
            >
                <fieldset
                    v-for="(c, i) in grid.criteria"
                    :key="i"
                    class="grid gap-3 rounded-md border p-3 sm:grid-cols-6"
                    :disabled="!editable"
                >
                    <legend class="px-1 text-sm font-medium">
                        Critère {{ i + 1 }}
                    </legend>
                    <div class="sm:col-span-3">
                        <Champ
                            :id="`c-label-${i}`"
                            label="Libellé"
                            :error="err(`criteria.${i}.label`)"
                            required
                            ><input
                                :id="`c-label-${i}`"
                                v-model="c.label"
                                class="champ"
                                required
                        /></Champ>
                    </div>
                    <Champ :id="`c-type-${i}`" label="Type">
                        <select
                            :id="`c-type-${i}`"
                            v-model="c.type"
                            class="champ"
                        >
                            <option
                                v-for="t in criterionTypes"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                    </Champ>
                    <template v-if="c.type === 'note'">
                        <Champ
                            :id="`c-max-${i}`"
                            label="Barème"
                            :error="err(`criteria.${i}.max_score`)"
                            required
                            ><input
                                :id="`c-max-${i}`"
                                v-model="c.max_score"
                                type="number"
                                min="1"
                                step="0.5"
                                class="champ"
                        /></Champ>
                        <Champ
                            :id="`c-weight-${i}`"
                            label="Poids"
                            :error="err(`criteria.${i}.weight`)"
                            required
                            ><input
                                :id="`c-weight-${i}`"
                                v-model="c.weight"
                                type="number"
                                min="0.5"
                                step="0.5"
                                class="champ"
                        /></Champ>
                    </template>
                    <div class="sm:col-span-5">
                        <Champ
                            :id="`c-guide-${i}`"
                            label="Consigne pour les évaluateurs"
                        >
                            <textarea
                                :id="`c-guide-${i}`"
                                v-model="c.guidance"
                                rows="2"
                                class="champ"
                            />
                        </Champ>
                    </div>
                    <div class="self-end">
                        <button
                            v-if="editable"
                            type="button"
                            class="btn-secondaire btn-petit"
                            @click="grid.criteria.splice(i, 1)"
                        >
                            Retirer
                        </button>
                    </div>
                </fieldset>
                <p
                    v-if="grid.errors.criteria"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ grid.errors.criteria }}
                </p>
                <div v-if="editable" class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="btn-secondaire"
                        @click="
                            grid.criteria.push({
                                label: '',
                                guidance: '',
                                type: 'note',
                                max_score: 10,
                                weight: 1,
                            })
                        "
                    >
                        Ajouter un critère noté
                    </button>
                    <button
                        type="button"
                        class="btn-secondaire"
                        @click="
                            grid.criteria.push({
                                label: '',
                                guidance: '',
                                type: 'eliminatoire',
                                max_score: null,
                                weight: null,
                            })
                        "
                    >
                        Ajouter un critère éliminatoire
                    </button>
                    <button
                        type="submit"
                        class="btn-primaire"
                        :disabled="grid.processing"
                    >
                        Enregistrer la grille
                    </button>
                </div>
            </form>
        </section>

        <section
            v-if="conflicts.length"
            class="carte space-y-2"
            aria-labelledby="conflits"
        >
            <h2 id="conflits" class="font-semibold">
                Conflits d'intérêts déclarés
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="c in conflicts"
                    :key="c.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-2"
                >
                    <span
                        ><strong>{{ c.member }}</strong> ne note pas
                        <strong>{{ c.candidate }}</strong> ({{ c.reference }}) —
                        déclaré le {{ c.declared_at
                        }}<span v-if="c.comment"> : {{ c.comment }}</span></span
                    >
                    <button
                        v-if="can.manage"
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="lift(c.id)"
                    >
                        Lever le conflit…
                    </button>
                </li>
            </ul>
        </section>
    </AvisPage>
</template>
