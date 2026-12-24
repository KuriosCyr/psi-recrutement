<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import Champ from '@/components/app/Champ.vue';
import Page from '@/components/app/Page.vue';
import Pagination from '@/components/app/Pagination.vue';

defineProps<{ questions: any; categories: string[]; filter: string | null }>();
const form = useForm({
    category: '',
    text: '',
    options: ['', '', '', ''],
    correct_option: null as number | null, // à choisir : jamais de bonne réponse par défaut
    points: 1,
    is_active: true,
});
const filterBy = (e: Event) =>
    router.get(
        '/interne/qcm-questions',
        { categorie: (e.target as HTMLSelectElement).value || undefined },
        { preserveState: true },
    );
const submit = () =>
    form
        .transform((d) => ({
            ...d,
            options: d.options.filter((o) => o.trim() !== ''),
        }))
        .post('/interne/qcm-questions', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
const remove = (id: number) =>
    confirm('Retirer cette question de la banque ?') &&
    router.delete(`/interne/qcm-questions/${id}`, { preserveScroll: true });
</script>

<template>
    <Page
        title="Banque de questions QCM"
        subtitle="Questions réutilisables dans les tests en ligne de tous les avis."
    >
        <section class="carte space-y-3" aria-labelledby="ajout">
            <h2 id="ajout" class="font-semibold">Ajouter une question</h2>
            <form class="space-y-3" novalidate @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-[14rem_1fr_7rem]">
                    <Champ
                        id="category"
                        label="Catégorie"
                        :error="form.errors.category"
                        ><input
                            id="category"
                            v-model="form.category"
                            class="champ"
                            list="categories" /><datalist id="categories">
                            <option
                                v-for="c in categories"
                                :key="c"
                                :value="c"
                            /></datalist
                    ></Champ>
                    <Champ
                        id="text"
                        label="Question"
                        :error="form.errors.text"
                        required
                        ><input
                            id="text"
                            v-model="form.text"
                            class="champ"
                            required
                    /></Champ>
                    <Champ
                        id="points"
                        label="Points"
                        :error="form.errors.points"
                        required
                        ><input
                            id="points"
                            v-model="form.points"
                            type="number"
                            min="0.5"
                            step="0.5"
                            class="champ"
                    /></Champ>
                </div>
                <fieldset class="grid gap-2 sm:grid-cols-2">
                    <legend class="text-sm font-medium">
                        Options (cochez la bonne réponse)
                    </legend>
                    <label
                        v-for="(_, i) in form.options"
                        :key="i"
                        class="flex items-center gap-2"
                    >
                        <input
                            v-model="form.correct_option"
                            type="radio"
                            required
                            :value="i"
                            name="correct"
                            :aria-label="`L'option ${i + 1} est la bonne réponse`"
                        />
                        <input
                            v-model="form.options[i]"
                            class="champ"
                            :placeholder="`Option ${i + 1}`"
                            :aria-label="`Option ${i + 1}`"
                        />
                    </label>
                </fieldset>
                <p
                    v-if="form.errors.options"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ form.errors.options }}
                </p>
                <button
                    type="submit"
                    class="btn-primaire"
                    :disabled="form.processing"
                >
                    Ajouter à la banque
                </button>
            </form>
        </section>

        <div class="max-w-xs">
            <label for="filtre" class="sr-only">Catégorie</label>
            <select
                id="filtre"
                class="champ"
                :value="filter ?? ''"
                @change="filterBy"
            >
                <option value="">Toutes les catégories</option>
                <option v-for="c in categories" :key="c" :value="c">
                    {{ c }}
                </option>
            </select>
        </div>
        <ul class="space-y-2">
            <li
                v-for="q in questions.data"
                :key="q.id"
                class="carte text-sm"
                :class="{ 'opacity-60': !q.is_active }"
            >
                <div class="flex items-start justify-between gap-2">
                    <p>
                        <span v-if="q.category" class="etiquette mr-1">{{
                            q.category
                        }}</span><strong>{{ q.text }}</strong>
                        <span class="text-muted-foreground"
                            >({{ q.points }} pt)</span
                        ><span v-if="!q.is_active" class="etiquette ml-1"
                            >Désactivée</span
                        >
                    </p>
                    <button
                        type="button"
                        class="btn-secondaire btn-petit"
                        @click="remove(q.id)"
                    >
                        Retirer
                    </button>
                </div>
                <ol class="mt-1 list-decimal pl-5">
                    <li
                        v-for="(o, i) in q.options"
                        :key="i"
                        :class="{
                            'font-semibold text-green-800 dark:text-lime-300':
                                i === q.correct_option,
                        }"
                    >
                        {{ o }}<span v-if="i === q.correct_option"> ✓</span>
                    </li>
                </ol>
            </li>
        </ul>
        <p v-if="!questions.data.length" class="text-sm text-muted-foreground">
            La banque est vide.
        </p>
        <Pagination :links="questions.links" />
    </Page>
</template>
