<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import StatutBadge from '@/components/app/StatutBadge.vue';

/** Une candidature vue par le candidat : statut public, convocations, désistement. */
const props = defineProps<{ application: any; withdrawUrl: string }>();

const withdraw = () => {
    if (
        confirm(
            'Confirmez-vous votre désistement ? Cette décision est définitive pour cet avis.',
        )
    ) {
        router.post(props.withdrawUrl, {}, { preserveScroll: true });
    }
};
</script>

<template>
    <article class="space-y-3 rounded-lg border p-4">
        <header class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold">
                    <Link
                        :href="`/avis/${application.posting.slug}`"
                        class="hover:underline"
                        >{{ application.posting.title }}</Link
                    >
                </h2>
                <p class="text-xs text-neutral-600">
                    Dossier {{ application.reference }} · déposé le
                    {{ application.submitted_at }}
                </p>
            </div>
            <StatutBadge
                :value="application.status"
                :label="application.status_label"
            />
        </header>

        <div
            v-for="(c, i) in application.convocations"
            :key="i"
            class="rounded-md border border-indigo-200 bg-indigo-50 p-3 text-sm"
        >
            <p class="font-semibold">Convocation : {{ c.title }}</p>
            <p v-if="c.date">{{ c.date }}</p>
            <p v-if="c.location">Lieu : {{ c.location }}</p>
            <p v-if="c.visio_link">
                Lien visio :
                <a
                    :href="c.visio_link"
                    class="lien"
                    target="_blank"
                    rel="noopener"
                    >{{ c.visio_link }}</a
                >
            </p>
            <p v-if="c.qcm_url">
                <a :href="c.qcm_url" class="lien">Accéder au test en ligne</a>
            </p>
        </div>

        <button
            v-if="application.can_withdraw"
            type="button"
            class="btn-secondaire btn-petit"
            @click="withdraw"
        >
            Me désister
        </button>
    </article>
</template>
