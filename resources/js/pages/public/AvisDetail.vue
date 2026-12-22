<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps<{ posting: any }>();
const p = props.posting;
const shareText = encodeURIComponent(`${p.title} — PSI Bénin : ${p.url}`);
const copied = ref(false);
const copy = async () => {
    try {
        await navigator.clipboard.writeText(p.url);
        copied.value = true;
    } catch {
        window.prompt('Copiez ce lien :', p.url);
    }
};
</script>

<template>
    <PublicLayout :title="p.title">
        <nav class="text-sm" aria-label="Fil d'Ariane">
            <Link href="/" class="lien">← Tous les avis</Link>
        </nav>

        <article class="space-y-4">
            <header
                class="rounded-lg border-l-4 border-l-[var(--psi-accent)] bg-[var(--psi-fond-doux)] p-4"
            >
                <p class="text-xs text-neutral-600">
                    {{ p.type }} · Réf. {{ p.reference }}
                </p>
                <h1
                    class="mt-1 text-2xl font-semibold text-[var(--psi-primaire)]"
                >
                    {{ p.title }}
                </h1>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-neutral-600">Contrat</dt>
                        <dd class="font-medium">{{ p.contract }}</dd>
                    </div>
                    <div>
                        <dt class="text-neutral-600">Lieu</dt>
                        <dd class="font-medium">{{ p.location }}</dd>
                    </div>
                    <div>
                        <dt class="text-neutral-600">Postes</dt>
                        <dd class="font-medium">{{ p.positions_count }}</dd>
                    </div>
                    <div>
                        <dt class="text-neutral-600">Date limite</dt>
                        <dd class="font-medium">{{ p.closes_at ?? '—' }}</dd>
                    </div>
                </dl>
            </header>

            <p
                v-if="!p.is_open"
                role="status"
                class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
            >
                Cet avis est clos : les candidatures ne sont plus acceptées.
            </p>
            <Link
                v-else
                :href="`/avis/${p.slug}/postuler`"
                class="btn-primaire w-full py-3 text-base sm:w-auto"
                >Postuler à cet avis</Link
            >

            <section aria-labelledby="desc">
                <h2 id="desc" class="text-lg font-semibold">
                    Description du poste
                </h2>
                <div class="texte-riche mt-2" v-html="p.description_html" />
            </section>
            <section v-if="p.profile_html" aria-labelledby="profil">
                <h2 id="profil" class="text-lg font-semibold">
                    Profil recherché
                </h2>
                <div class="texte-riche mt-2" v-html="p.profile_html" />
            </section>

            <Link
                v-if="p.is_open"
                :href="`/avis/${p.slug}/postuler`"
                class="btn-primaire w-full py-3 text-base sm:w-auto"
                >Postuler à cet avis</Link
            >

            <section
                class="flex flex-wrap items-center gap-2 border-t pt-4"
                aria-label="Partager cet avis"
            >
                <span class="text-sm font-medium">Partager :</span>
                <a
                    :href="`https://wa.me/?text=${shareText}`"
                    target="_blank"
                    rel="noopener"
                    class="btn-secondaire btn-petit"
                    >WhatsApp</a
                >
                <a
                    :href="`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(p.url)}`"
                    target="_blank"
                    rel="noopener"
                    class="btn-secondaire btn-petit"
                    >LinkedIn</a
                >
                <button
                    type="button"
                    class="btn-secondaire btn-petit"
                    @click="copy"
                >
                    {{ copied ? 'Lien copié ✓' : 'Copier le lien' }}
                </button>
                <a
                    :href="`/avis/${p.slug}/pdf`"
                    class="btn-secondaire btn-petit"
                    >Version PDF</a
                >
            </section>
            <p class="text-xs text-neutral-600">
                PSI Bénin ne demande aucun frais aux candidats, à aucune étape
                du recrutement.
            </p>
        </article>
    </PublicLayout>
</template>
