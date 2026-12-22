<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AvisPage from '@/components/app/AvisPage.vue';
import EpreuveForm from '@/components/app/EpreuveForm.vue';

defineProps<{
    posting: any;
    tests: any[];
    types: { value: string; label: string }[];
    eligible: number;
    can: { manage: boolean };
}>();
const form = useForm({
    type: 'ecrit',
    title: '',
    scheduled_at: '',
    location: '',
    visio_link: '',
    max_score: 20,
    weight: 1,
    eliminatory_threshold: null as number | null,
    duration_minutes: null as number | null,
    instructions: '',
});
</script>

<template>
    <AvisPage :posting="posting" current="epreuves" title="Épreuves">
        <p class="text-sm text-muted-foreground">
            {{ eligible }} candidat(s) présélectionné(s) ou convoqué(s). Les
            convocations s'envoient à l'étape « Épreuves ».
        </p>
        <div class="overflow-x-auto rounded-lg border">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Épreuve</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Barème</th>
                        <th>Poids</th>
                        <th>Seuil éliminatoire</th>
                        <th>Convoqués</th>
                        <th>Notés</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in tests" :key="t.id">
                        <td>
                            <Link
                                :href="`/interne/epreuves/${t.id}`"
                                class="lien"
                                >{{ t.title }}</Link
                            >
                        </td>
                        <td>{{ t.type_label }}</td>
                        <td>{{ t.scheduled_at ?? '—' }}</td>
                        <td>/{{ t.max_score }}</td>
                        <td>{{ t.weight }}</td>
                        <td>{{ t.eliminatory_threshold ?? '—' }}</td>
                        <td>{{ t.convoked_count }}</td>
                        <td>{{ t.scored_count }}</td>
                    </tr>
                    <tr v-if="!tests.length">
                        <td
                            colspan="8"
                            class="py-4 text-center text-muted-foreground"
                        >
                            Aucune épreuve définie.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <section
            v-if="can.manage"
            class="carte space-y-3"
            aria-labelledby="nouvelle"
        >
            <h2 id="nouvelle" class="font-semibold">Ajouter une épreuve</h2>
            <form
                class="space-y-3"
                novalidate
                @submit.prevent="
                    form.post(`/interne/avis/${posting.id}/epreuves`)
                "
            >
                <EpreuveForm :form="form" :types="types" />
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Créer l'épreuve
                </button>
            </form>
        </section>
    </AvisPage>
</template>
