<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AvisPage from '@/components/app/AvisPage.vue';
import DossierContenu from '@/components/app/DossierContenu.vue';
import StatutBadge from '@/components/app/StatutBadge.vue';

const props = defineProps<{
    posting: any;
    application: any;
    history: any[];
    duplicates: any[];
    transitions: { value: string; label: string; needs_reason: boolean }[];
}>();
const form = useForm({ status: '', reason: '' });
const needsReason = computed(
    () =>
        props.transitions.find((t) => t.value === form.status)?.needs_reason ??
        false,
);
const submit = () =>
    form.post(`/interne/dossiers/${props.application.id}/statut`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <AvisPage
        :posting="posting"
        current="dossiers"
        :title="application.full_name"
    >
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <Link :href="`/interne/avis/${posting.id}/dossiers`" class="lien"
                >← Tous les dossiers</Link
            >
            <span>Statut du dossier :</span>
            <StatutBadge
                :value="application.status"
                :label="
                    application.status_label +
                    (application.reserve_rank
                        ? ` n° ${application.reserve_rank}`
                        : '')
                "
            />
        </div>

        <section
            v-if="duplicates.length"
            role="alert"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10"
        >
            <p class="font-semibold">
                Doublon possible : {{ duplicates.length }} autre(s) dossier(s)
                de cet avis partagent les mêmes coordonnées.
            </p>
            <ul class="mt-1 list-disc pl-5">
                <li v-for="d in duplicates" :key="d.id">
                    <Link :href="`/interne/dossiers/${d.id}`" class="lien"
                        >{{ d.full_name }} ({{ d.reference }})</Link
                    >
                    — même {{ d.same.join(' et même ') }} · {{ d.source }} ·
                    {{ d.status_label }}
                </li>
            </ul>
        </section>

        <DossierContenu :application="application" />

        <div class="grid gap-4 lg:grid-cols-2">
            <section
                v-if="transitions.length"
                class="carte space-y-3"
                aria-labelledby="changer"
            >
                <h2 id="changer" class="font-semibold">Changer le statut</h2>
                <form class="space-y-3" @submit.prevent="submit">
                    <div>
                        <label for="status" class="text-sm font-medium"
                            >Nouveau statut</label
                        >
                        <select
                            id="status"
                            v-model="form.status"
                            class="champ"
                            required
                        >
                            <option value="" disabled>Choisir…</option>
                            <option
                                v-for="t in transitions"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="reason" class="text-sm font-medium"
                            >Motif
                            <span
                                v-if="needsReason"
                                class="text-red-700 dark:text-red-300"
                                >* obligatoire</span
                            ></label
                        >
                        <textarea
                            id="reason"
                            v-model="form.reason"
                            rows="2"
                            class="champ"
                            :required="needsReason"
                        />
                    </div>
                    <button
                        type="submit"
                        class="btn-primaire"
                        :disabled="form.processing || !form.status"
                    >
                        Enregistrer
                    </button>
                </form>
            </section>

            <section class="carte" aria-labelledby="historique">
                <h2 id="historique" class="mb-2 font-semibold">
                    Historique du dossier
                </h2>
                <ol class="space-y-2 text-sm">
                    <li
                        v-for="(h, i) in history"
                        :key="i"
                        class="border-l-2 pl-3"
                    >
                        <p>
                            <strong>{{ h.to }}</strong><span
                                v-if="h.from"
                                class="text-muted-foreground"
                            >
                                (auparavant : {{ h.from }})</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ h.at }} · {{ h.actor }}
                        </p>
                        <p v-if="h.reason">Motif : {{ h.reason }}</p>
                    </li>
                </ol>
            </section>
        </div>
    </AvisPage>
</template>
