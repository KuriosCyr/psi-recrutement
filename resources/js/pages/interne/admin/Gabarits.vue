<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';
import { sendJson } from '@/lib/http';

const props = defineProps<{ templates: any[] }>();
const current = ref<any>(props.templates[0] ?? null);
const form = useForm({
    subject: current.value?.subject ?? '',
    body: current.value?.body ?? '',
});
const preview = ref<{ subject: string; html: string } | null>(null);
const previewing = ref(false);
const url = () => `/interne/admin/gabarits/${current.value.id}`;
const showPreview = async () => {
    previewing.value = true;
    form.clearErrors();

    try {
        const response = await sendJson('POST', `${url()}/apercu`, form.data());
        const result = await response.json();

        if (response.status === 422) {
            Object.entries(result.errors as Record<string, string[]>).forEach(
                ([field, messages]) =>
                    form.setError(field as 'subject' | 'body', messages[0]),
            );
        } else if (response.ok) {
            preview.value = result;
        } else {
            throw new Error(String(response.status));
        }
    } catch {
        form.setError('body', "L'aperçu n'a pas pu être chargé. Réessayez.");
    } finally {
        previewing.value = false;
    }
};
const sendTest = () => form.post(`${url()}/essai`, { preserveScroll: true });
const open = (t: any) => {
    preview.value = null;
    current.value = t;
    form.subject = t.subject;
    form.body = t.body;
    form.clearErrors();
};
const save = () =>
    form.put(`/interne/admin/gabarits/${current.value.id}`, {
        preserveScroll: true,
    });
const reset = () =>
    confirm('Rétablir le texte par défaut de ce modèle ?') &&
    router.put(
        `/interne/admin/gabarits/${current.value.id}`,
        { reset: true },
        {
            preserveScroll: true,
            onSuccess: (page) =>
                open(
                    (page.props.templates as any[]).find(
                        (t) => t.id === current.value.id,
                    ),
                ),
        },
    );
</script>

<template>
    <Page
        title="Modèles d'e-mails"
        subtitle="Textes des e-mails envoyés automatiquement. Les variables entre accolades sont remplacées à l'envoi."
    >
        <div class="grid gap-4 lg:grid-cols-[18rem_1fr]">
            <nav aria-label="Modèles">
                <ul class="space-y-1">
                    <li v-for="t in templates" :key="t.id">
                        <button
                            type="button"
                            class="w-full rounded-md border px-3 py-2 text-left text-sm"
                            :class="
                                current?.id === t.id
                                    ? 'border-primary bg-muted font-medium'
                                    : 'hover:bg-accent'
                            "
                            :aria-current="current?.id === t.id"
                            @click="open(t)"
                        >
                            {{ t.name
                            }}<span v-if="t.modified" class="etiquette ml-1"
                                >modifié</span
                            >
                        </button>
                    </li>
                </ul>
            </nav>
            <form v-if="current" class="carte space-y-3" @submit.prevent="save">
                <h2 class="font-semibold">{{ current.name }}</h2>
                <p class="text-sm text-muted-foreground">
                    Variables disponibles :
                    <code
                        v-for="v in current.variables"
                        :key="v"
                        class="mr-1 rounded bg-muted px-1"
                        v-text="`{{ ${v} }}`"
                    />
                </p>
                <Champ
                    id="subject"
                    label="Objet"
                    :error="form.errors.subject"
                    required
                    ><input
                        id="subject"
                        v-model="form.subject"
                        class="champ"
                        required
                /></Champ>
                <Champ
                    id="body"
                    label="Contenu"
                    hint="Mise en forme simple : ligne vide entre les paragraphes, **gras**, « - » pour une liste."
                    :error="form.errors.body"
                    required
                >
                    <textarea
                        id="body"
                        v-model="form.body"
                        rows="14"
                        class="champ font-mono"
                        required
                    />
                </Champ>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="submit"
                        class="btn-primaire"
                        :disabled="form.processing"
                    >
                        Enregistrer
                    </button>
                    <button
                        type="button"
                        class="btn-secondaire"
                        :disabled="previewing"
                        @click="showPreview"
                    >
                        Aperçu
                    </button>
                    <button
                        type="button"
                        class="btn-secondaire"
                        :disabled="form.processing"
                        @click="sendTest"
                    >
                        M'envoyer un essai
                    </button>
                    <button
                        v-if="current.modified"
                        type="button"
                        class="btn-secondaire"
                        @click="reset"
                    >
                        Rétablir le texte par défaut
                    </button>
                </div>
                <section v-if="preview" aria-labelledby="apercu">
                    <h3 id="apercu" class="mb-2 text-sm">
                        <span class="text-muted-foreground"
                            >Aperçu avec des données fictives. Objet :</span
                        >
                        <strong> {{ preview.subject }}</strong>
                    </h3>
                    <iframe
                        :srcdoc="preview.html"
                        sandbox=""
                        title="Aperçu de l'e-mail"
                        class="h-[36rem] w-full rounded-md border bg-white"
                    />
                </section>
            </form>
        </div>
    </Page>
</template>
