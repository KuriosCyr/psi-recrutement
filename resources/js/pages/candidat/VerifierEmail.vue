<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormulaireCandidat from '@/components/app/FormulaireCandidat.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{ status?: string }>();
const form = useForm({});
</script>

<template>
    <PublicLayout title="Confirmez votre adresse e-mail">
        <FormulaireCandidat
            title="Confirmez votre adresse e-mail"
            intro="Nous venons de vous envoyer un e-mail. Ouvrez-le et cliquez sur le lien pour activer votre espace. Pensez à regarder dans les courriers indésirables."
        >
            <p
                v-if="status"
                role="status"
                class="rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-900"
            >
                {{ status }}
            </p>
            <button
                type="button"
                class="btn-secondaire w-full"
                :disabled="form.processing"
                @click="form.post('/candidat/verification/renvoyer')"
            >
                Renvoyer l'e-mail de confirmation
            </button>
        </FormulaireCandidat>
    </PublicLayout>
</template>
