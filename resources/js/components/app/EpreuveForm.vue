<script setup lang="ts">
import Champ from '@/components/app/Champ.vue';

/** Champs communs à la création et à la modification d'une épreuve. */
const props = defineProps<{
    form: any;
    types: { value: string; label: string }[];
    lockType?: boolean;
    rulesLocked?: boolean;
}>();

// Le formulaire (useForm) appartient à la page parente : on travaille sur le même objet.
const f = props.form;
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Champ id="t-type" label="Type" :error="f.errors.type" required>
            <select
                id="t-type"
                v-model="f.type"
                class="champ"
                :disabled="lockType"
            >
                <option v-for="t in types" :key="t.value" :value="t.value">
                    {{ t.label }}
                </option>
            </select>
        </Champ>
        <div class="lg:col-span-2">
            <Champ
                id="t-title"
                label="Intitulé"
                :error="f.errors.title"
                required
                ><input id="t-title" v-model="f.title" class="champ" required
            /></Champ>
        </div>
        <Champ
            id="t-date"
            :label="f.type === 'qcm' ? 'Ouverture du test' : 'Date et heure'"
            :error="f.errors.scheduled_at"
            ><input
                id="t-date"
                v-model="f.scheduled_at"
                type="datetime-local"
                class="champ"
        /></Champ>
        <template v-if="f.type !== 'qcm'">
            <div class="lg:col-span-2">
                <Champ id="t-lieu" label="Lieu" :error="f.errors.location"
                    ><input id="t-lieu" v-model="f.location" class="champ"
                /></Champ>
            </div>
            <div class="lg:col-span-2">
                <Champ
                    id="t-visio"
                    label="Lien visio"
                    :error="f.errors.visio_link"
                    ><input
                        id="t-visio"
                        v-model="f.visio_link"
                        type="url"
                        class="champ"
                        placeholder="https://…"
                /></Champ>
            </div>
        </template>
        <Champ
            v-else
            id="t-duree"
            label="Durée (minutes)"
            :error="f.errors.duration_minutes"
            required
            ><input
                id="t-duree"
                v-model="f.duration_minutes"
                type="number"
                min="1"
                class="champ"
        /></Champ>
        <Champ id="t-max" label="Barème" :error="f.errors.max_score" required
            ><input
                id="t-max"
                v-model="f.max_score"
                type="number"
                min="1"
                step="0.5"
                class="champ"
        /></Champ>
        <Champ id="t-poids" label="Poids" :error="f.errors.weight" required
            ><input
                id="t-poids"
                v-model="f.weight"
                type="number"
                min="0.5"
                step="0.5"
                class="champ"
        /></Champ>
        <Champ
            id="t-seuil"
            label="Seuil éliminatoire"
            hint="Facultatif. En dessous : non classable."
            :error="f.errors.eliminatory_threshold"
        >
            <input
                id="t-seuil"
                v-model="f.eliminatory_threshold"
                type="number"
                min="0"
                step="0.5"
                class="champ"
            />
        </Champ>
        <div class="sm:col-span-2 lg:col-span-4">
            <Champ
                id="t-consignes"
                label="Consignes (reprises dans la convocation)"
                :error="f.errors.instructions"
            >
                <textarea
                    id="t-consignes"
                    v-model="f.instructions"
                    rows="2"
                    class="champ"
                />
            </Champ>
        </div>
        <div v-if="rulesLocked" class="sm:col-span-2 lg:col-span-4">
            <Champ
                id="t-motif"
                label="Motif du changement de barème, poids ou seuil"
                hint="Des notes existent : ces règles sont figées. Seul le DRH peut les corriger, avec un motif."
                :error="f.errors.rules_reason"
            >
                <input id="t-motif" v-model="f.rules_reason" class="champ" />
            </Champ>
        </div>
    </div>
</template>
