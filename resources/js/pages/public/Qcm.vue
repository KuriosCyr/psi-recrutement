<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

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

const submit = () => {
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

onMounted(() => {
    if (props.state !== 'en_cours') {
        return;
    }

    // Les réponses sont gardées sur l'appareil : une coupure ou un rechargement ne les efface pas.
    try {
        Object.assign(
            form.answers,
            JSON.parse(localStorage.getItem(storageKey) ?? '{}'),
        );
    } catch {
        /* rien à restaurer */
    }

    timer = setInterval(() => {
        seconds.value = Math.max(0, seconds.value - 1);

        if (seconds.value === 0) {
            clearInterval(timer);
            submit(); // envoi automatique à la fin du temps
        }
    }, 1000);
});
watch(
    () => form.answers,
    (a) => localStorage.setItem(storageKey, JSON.stringify(a)),
    { deep: true },
);
onUnmounted(() => {
    clearInterval(timer);
    stop();
});
</script>

<template>
    <PublicLayout :title="test.title">
        <header>
            <p class="text-xs text-neutral-600">{{ test.posting }}</p>
            <h1 class="text-xl font-semibold">{{ test.title }}</h1>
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
                    Vos réponses sont gardées sur votre téléphone en cas de
                    coupure.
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
                    >{{ answered }} / {{ questions.length }} réponses</span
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
