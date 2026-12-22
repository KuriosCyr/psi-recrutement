<script setup lang="ts">
import { ref } from 'vue';

/**
 * Envoi d'un fichier avant le formulaire, pensé pour les connexions lentes :
 * contrôle local (type, taille) avant d'utiliser des données mobiles, barre de progression,
 * message clair en cas d'échec et bouton « Réessayer » sans rien perdre du formulaire.
 */
export type Uploaded = { token: string; name: string; size: number };

const props = defineProps<{
    id: string;
    modelValue: Uploaded | null;
    maxMb: number;
    extensions: string[];
}>();
const emit = defineEmits<{
    'update:modelValue': [value: Uploaded | null];
    busy: [value: boolean];
}>();

const state = ref<'idle' | 'uploading' | 'error'>('idle');
const progress = ref(0);
const message = ref('');
const canRetry = ref(false);
let pending: File | null = null;
let xhr: XMLHttpRequest | null = null;

const xsrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
const megabytes = (bytes: number) =>
    (bytes / 1048576).toFixed(1).replace('.', ',');

function fail(text: string, retry: boolean) {
    state.value = 'error';
    message.value = text;
    canRetry.value = retry;
    emit('busy', false);
}

function start(file: File) {
    pending = file;
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';

    if (!props.extensions.includes(ext)) {
        return fail(
            `Format non accepté. Formats acceptés : ${props.extensions.join(', ').toUpperCase()}.`,
            false,
        );
    }

    if (file.size > props.maxMb * 1048576) {
        return fail(
            `Fichier trop lourd (${megabytes(file.size)} Mo). Maximum : ${props.maxMb} Mo.`,
            false,
        );
    }

    state.value = 'uploading';
    progress.value = 0;
    message.value = '';
    emit('busy', true);

    const data = new FormData();
    data.append('file', file);
    xhr = new XMLHttpRequest();
    xhr.open('POST', '/televersements');
    xhr.setRequestHeader('X-XSRF-TOKEN', xsrf());
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.timeout = 240000;
    xhr.upload.onprogress = (e) => {
        if (e.lengthComputable) {
            progress.value = Math.round((e.loaded / e.total) * 100);
        }
    };
    xhr.onload = () => {
        const status = xhr!.status;

        if (status === 200) {
            pending = null;
            state.value = 'idle';
            emit('busy', false);
            emit('update:modelValue', JSON.parse(xhr!.responseText));
        } else if (status === 422) {
            fail(
                JSON.parse(xhr!.responseText)?.errors?.file?.[0] ??
                    'Fichier refusé.',
                false,
            );
        } else if (status === 419) {
            fail(
                'Votre session a expiré. Rechargez la page : votre saisie est conservée.',
                false,
            );
        } else if (status === 429) {
            fail(
                "Trop d'envois en peu de temps. Patientez une minute puis réessayez.",
                true,
            );
        } else if (status === 413) {
            fail(
                'Fichier trop lourd pour le serveur. Réduisez sa taille.',
                false,
            );
        } else {
            fail("L'envoi a échoué. Réessayez.", true);
        }
    };
    xhr.onerror = xhr.ontimeout = () =>
        fail(
            'La connexion a été interrompue. Votre formulaire est conservé : appuyez sur « Réessayer ».',
            true,
        );
    xhr.send(data);
}

function choose(e: Event) {
    const input = e.target as HTMLInputElement;

    if (input.files?.[0]) {
        start(input.files[0]);
    }

    input.value = '';
}

function cancel() {
    xhr?.abort();
    state.value = 'idle';
    emit('busy', false);
}
</script>

<template>
    <div>
        <div
            v-if="modelValue"
            class="flex items-center justify-between gap-2 rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm"
        >
            <span class="min-w-0 truncate"
                ><span aria-hidden="true">✓ </span>{{ modelValue.name }}
                <span class="text-neutral-600"
                    >({{ megabytes(modelValue.size) }} Mo)</span
                ></span
            >
            <button
                type="button"
                class="btn-secondaire btn-petit shrink-0"
                @click="emit('update:modelValue', null)"
            >
                Retirer
            </button>
        </div>
        <template v-else>
            <input
                :id="id"
                type="file"
                class="champ"
                :accept="extensions.map((e) => '.' + e).join(',')"
                :disabled="state === 'uploading'"
                :aria-describedby="`${id}-etat`"
                @change="choose"
            />
            <div :id="`${id}-etat`" aria-live="polite">
                <div v-if="state === 'uploading'" class="mt-2 space-y-1">
                    <progress class="h-2 w-full" :value="progress" max="100">
                        {{ progress }} %
                    </progress>
                    <p class="flex items-center justify-between text-sm">
                        <span>Envoi en cours… {{ progress }} %</span>
                        <button type="button" class="lien" @click="cancel">
                            Annuler
                        </button>
                    </p>
                </div>
                <div
                    v-if="state === 'error'"
                    role="alert"
                    class="mt-2 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-900"
                >
                    <p>{{ message }}</p>
                    <button
                        v-if="canRetry && pending"
                        type="button"
                        class="btn-secondaire btn-petit mt-2"
                        @click="start(pending!)"
                    >
                        Réessayer
                    </button>
                </div>
            </div>
        </template>
    </div>
</template>
