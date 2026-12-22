<script setup lang="ts">
import Champ from '@/components/app/Champ.vue';

/** Champs communs à la création et à la modification d'une épreuve. */
defineProps<{ form: any; types: { value: string; label: string }[]; lockType?: boolean }>();
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Champ id="t-type" label="Type" :error="form.errors.type" required>
            <select id="t-type" v-model="form.type" class="champ" :disabled="lockType"><option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option></select>
        </Champ>
        <div class="lg:col-span-2"><Champ id="t-title" label="Intitulé" :error="form.errors.title" required><input id="t-title" v-model="form.title" class="champ" required /></Champ></div>
        <Champ id="t-date" :label="form.type === 'qcm' ? 'Ouverture du test' : 'Date et heure'" :error="form.errors.scheduled_at"><input id="t-date" v-model="form.scheduled_at" type="datetime-local" class="champ" /></Champ>
        <template v-if="form.type !== 'qcm'">
            <div class="lg:col-span-2"><Champ id="t-lieu" label="Lieu" :error="form.errors.location"><input id="t-lieu" v-model="form.location" class="champ" /></Champ></div>
            <div class="lg:col-span-2"><Champ id="t-visio" label="Lien visio" :error="form.errors.visio_link"><input id="t-visio" v-model="form.visio_link" type="url" class="champ" placeholder="https://…" /></Champ></div>
        </template>
        <Champ v-else id="t-duree" label="Durée (minutes)" :error="form.errors.duration_minutes" required><input id="t-duree" v-model="form.duration_minutes" type="number" min="1" class="champ" /></Champ>
        <Champ id="t-max" label="Barème" :error="form.errors.max_score" required><input id="t-max" v-model="form.max_score" type="number" min="1" step="0.5" class="champ" /></Champ>
        <Champ id="t-poids" label="Poids" :error="form.errors.weight" required><input id="t-poids" v-model="form.weight" type="number" min="0.5" step="0.5" class="champ" /></Champ>
        <Champ id="t-seuil" label="Seuil éliminatoire" hint="Facultatif. En dessous : non classable." :error="form.errors.eliminatory_threshold">
            <input id="t-seuil" v-model="form.eliminatory_threshold" type="number" min="0" step="0.5" class="champ" />
        </Champ>
        <div class="sm:col-span-2 lg:col-span-4"><Champ id="t-consignes" label="Consignes (reprises dans la convocation)" :error="form.errors.instructions"><textarea id="t-consignes" v-model="form.instructions" rows="2" class="champ" /></Champ></div>
    </div>
</template>
