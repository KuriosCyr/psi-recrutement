<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';

const props = defineProps<{
    settings: {
        key: string;
        label: string;
        value: string | number;
        default: string | number;
    }[];
}>();
const form = useForm(
    Object.fromEntries(props.settings.map((s) => [s.key, s.value])) as Record<
        string,
        string | number
    >,
);
const err = (key: string) => (form.errors as Record<string, string>)[key];
</script>

<template>
    <Page
        title="Paramètres"
        subtitle="Valeurs par défaut de l'organisation. Les règles de calcul peuvent être ajustées avis par avis."
    >
        <form
            class="carte max-w-2xl space-y-4"
            novalidate
            @submit.prevent="
                form.put('/interne/admin/parametres', { preserveScroll: true })
            "
        >
            <Champ
                v-for="s in settings"
                :id="s.key"
                :key="s.key"
                :label="s.label"
                :hint="`Valeur d'origine : ${s.default}`"
                :error="err(s.key)"
                required
            >
                <input
                    :id="s.key"
                    v-model="form[s.key]"
                    :type="s.key === 'version_consentement' ? 'text' : 'number'"
                    step="any"
                    class="champ max-w-48"
                    required
                />
            </Champ>
            <p class="text-sm text-muted-foreground">
                La durée de conservation s'applique aux dossiers non retenus des
                avis terminés : passé ce délai, ils sont anonymisés
                automatiquement chaque nuit.
            </p>
            <button
                type="submit"
                class="btn-primaire"
                :disabled="form.processing"
            >
                Enregistrer
            </button>
        </form>
    </Page>
</template>
