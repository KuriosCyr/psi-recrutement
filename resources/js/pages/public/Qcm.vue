<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { sendJson } from '@/lib/http';

const props = defineProps<{
    token: string;
    test: {
        title: string;
        posting: string;
        duration: number;
        count: number;
        instructions: string | null;
    };
    state: 'intro' | 'en_cours' | 'termine' | 'indisponible';
    message: string | null;
    remaining: number;
    saved: Record<number, number | null>;
    questions: { id: number; text: string; options: string[] }[];
}>();

const base = `/qcm/${props.token}`;
const storageKey = `qcm:${props.token}`;
const form = useForm({ answers: {} as Record<number, number | null> });
const seconds = ref(props.remaining);
const offline = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;

const clock = computed(
    () =>
        `${String(Math.floor(seconds.value / 60)).padStart(2, '0')}:${String(seconds.value % 60).padStart(2, '0')}`,
);
const answered = computed(
    () =>
        Object.values(form.answers).filter((v) => v !== null && v !== undefined)
            .length,
);

// Chaque réponse est aussi enregistrée sur le serveur : si le téléphone s'éteint, le travail fait est noté.
const savedAt = ref<'non' | 'oui' | 'attente'>('non');
let saveTimer: ReturnType<typeof setTimeout> | undefined;
let request: AbortController | undefined;
const saveDraft = async () => {
    request?.abort();
    const current = new AbortController();
    request = current;

    try {
        const response = await sendJson(
            'PUT',
            `${base}/reponses`,
            { answers: form.answers },
            current.signal,
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        // « saved: false » : test clos ou temps écoulé, rien n'a été écrit.
        savedAt.value = (await response.json()).saved ? 'oui' : 'non';
    } catch {
        // Un envoi plus récent a pris le relais : rien à signaler.
        if (!current.signal.aborted) {
            savedAt.value = 'attente';
            saveTimer = setTimeout(saveDraft, 10000);
        }
    }
};
const submit = () => {
    clearTimeout(saveTimer);
    request?.abort();
    offline.value = false;
    form.post(`${base}/reponses`, {
        onSuccess: () => localStorage.removeItem(storageKey),
    });
};
const start = () =>
    confirm(
        `Le chronomètre de ${props.test.duration} minutes démarre tout de suite et ne peut pas être arrêté. Commencer ?`,
    ) && router.post(`${base}/demarrer`);
const stop = router.on('exception', (event) => {
    event.preventDefault();
    offline.value = true;
});

// L'heure de fin sert de référence : un téléphone en veille ralentit les minuteries, pas l'horloge.
let endsAt = 0;
const tick = () => {
    seconds.value = Math.max(0, Math.round((endsAt - Date.now()) / 1000));

    if (seconds.value === 0) {
        clearInterval(timer);
        submit(); // envoi automatique à la fin du temps
    }
};
const begin = () => {
    // Les réponses sont gardées sur l'appareil et sur le serveur : un rechargement ne les efface pas.
    let local = {};

    try {
        local = JSON.parse(localStorage.getItem(storageKey) ?? '{}');
    } catch {
        /* rien à restaurer */
    }

    Object.assign(form.answers, props.saved, local);
    endsAt = Date.now() + props.remaining * 1000;
    seconds.value = props.remaining;
    clearInterval(timer);
    timer = setInterval(tick, 1000);
};

onMounted(() => {
    if (props.state === 'en_cours') {
        begin();
    }
});
// « Commencer » garde la même page affichée : le départ se voit au changement d'état, pas au montage.
watch(
    () => props.state,
    (state) => {
        if (state === 'en_cours') {
            begin();
        } else {
            clearInterval(timer);
            clearTimeout(saveTimer);
        }
    },
);
watch(
    () => form.answers,
    (a) => {
        if (props.state !== 'en_cours') {
            return;
        }

        try {
            localStorage.setItem(storageKey, JSON.stringify(a));
        } catch {
            /* stockage du navigateur indisponible : le serveur garde les réponses */
        }

        clearTimeout(saveTimer);
        saveTimer = setTimeout(saveDraft, 1000);
    },
    { deep: true },
);
onUnmounted(() => {
    clearInterval(timer);
    clearTimeout(saveTimer);
    request?.abort();
    stop();
});
</script>

<template>
    <PublicLayout :title="test.title">
        <header>
            <p class="text-xs text-neutral-600">{{ test.posting }}</p>
            <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">
                {{ test.title }}
            </h1>
        </header>

        <div
            v-if="state === 'indisponible'"
            role="status"
            class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ message }}
        </div>

        <div
            v-else-if="state === 'intro'"
            class="space-y-3 rounded-lg border p-4 text-sm"
        >
            <p>
                <strong>{{ test.count }} questions</strong> à choix unique ·
                <strong>{{ test.duration }} minutes</strong> ·
                <strong>une seule tentative</strong>.
            </p>
            <ul class="list-disc space-y-1 pl-5">
                <li>
                    Le temps démarre dès que vous appuyez sur « Commencer » et
                    continue même si vous fermez la page.
                </li>
                <li>
                    Installez-vous dans un endroit où la connexion est stable.
                    Vos réponses sont enregistrées au fur et à mesure.
                </li>
                <li>
                    À la fin du temps, vos réponses sont envoyées
                    automatiquement.
                </li>
            </ul>
            <p v-if="test.instructions" class="whitespace-pre-line">
                {{ test.instructions }}
            </p>
            <button
                type="button"
                class="btn-primaire w-full py-3 text-base sm:w-auto"
                @click="start"
            >
                Commencer le test
            </button>
        </div>

        <div
            v-else-if="state === 'termine'"
            role="status"
            class="rounded-lg border border-green-300 bg-green-50 p-4 text-sm text-green-900"
        >
            Votre test est terminé et vos réponses sont enregistrées. Le
            résultat sera pris en compte par le comité de recrutement.
        </div>

        <form v-else class="space-y-4" @submit.prevent="submit">
            <div
                class="sticky top-0 z-10 flex items-center justify-between rounded-md border bg-white p-3 shadow-sm"
                role="timer"
                aria-live="off"
            >
                <span class="text-sm"
                    >{{ answered }} / {{ questions.length }} réponses<span
                        class="block text-xs text-neutral-600"
                        role="status"
                        >{{
                            savedAt === 'oui'
                                ? 'Enregistré'
                                : savedAt === 'attente'
                                  ? 'Connexion coupée, nouvel essai…'
                                  : ''
                        }}</span
                    ></span
                >
                <span
                    class="text-lg font-semibold tabular-nums"
                    :class="{ 'text-red-700': seconds < 60 }"
                    >Temps restant : {{ clock }}</span
                >
            </div>
            <fieldset
                v-for="(q, i) in questions"
                :key="q.id"
                class="space-y-2 rounded-lg border p-4"
            >
                <legend class="px-1 font-medium">
                    {{ i + 1 }}. {{ q.text }}
                </legend>
                <label
                    v-for="(o, j) in q.options"
                    :key="j"
                    class="flex items-start gap-2 rounded p-2 text-sm hover:bg-neutral-50"
                >
                    <input
                        v-model="form.answers[q.id]"
                        type="radio"
                        :name="`q-${q.id}`"
                        :value="j"
                        class="mt-0.5 size-4"
                    />
                    {{ o }}
                </label>
            </fieldset>
            <p
                v-if="offline"
                role="alert"
                class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900"
            >
                La connexion a été interrompue : vos réponses ne sont pas encore
                envoyées. Elles sont conservées, appuyez de nouveau sur «
                Envoyer mes réponses ».
            </p>
            <button
                type="submit"
                class="btn-primaire w-full py-3 text-base sm:w-auto"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Envoi…' : 'Envoyer mes réponses' }}
            </button>
        </form>
    </PublicLayout>
</template>
