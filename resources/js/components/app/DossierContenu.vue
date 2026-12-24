<script setup lang="ts">
import { ref } from 'vue';

/** Contenu d'un dossier (identité, parcours, réponses, pièces) avec visionneuse intégrée des PDF et images. */
const props = defineProps<{ application: any }>();
const current = ref<any>(
    props.application.documents.find((d: any) => d.previewable) ?? null,
);
</script>

<template>
    <div class="grid gap-4 xl:grid-cols-2">
        <div class="space-y-4">
            <section class="carte text-sm" aria-labelledby="d-identite">
                <h2 id="d-identite" class="mb-2 font-semibold">Candidat</h2>
                <p
                    v-if="application.anonymized"
                    class="mb-2 rounded bg-muted p-2"
                >
                    Dossier anonymisé : les données d'identité et les pièces ont
                    été effacées.
                </p>
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">Nom et prénom</dt>
                        <dd class="font-medium">{{ application.full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Dossier</dt>
                        <dd>
                            {{ application.reference }} · reçu le
                            {{ application.submitted_at }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">E-mail</dt>
                        <dd class="break-all">
                            {{ application.email ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Téléphone</dt>
                        <dd>{{ application.phone ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Genre</dt>
                        <dd>{{ application.gender_label ?? 'Non précisé' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Date de naissance</dt>
                        <dd>{{ application.birth_date ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Ville</dt>
                        <dd>{{ application.city ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Nationalité</dt>
                        <dd>{{ application.nationality ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-muted-foreground">Source</dt>
                        <dd>
                            {{ application.source
                            }}<span v-if="application.source_note">
                                — {{ application.source_note }}</span
                            >
                        </dd>
                    </div>
                </dl>
            </section>

            <section v-if="application.motivation" class="carte text-sm">
                <h2 class="mb-2 font-semibold">Motivation</h2>
                <p class="whitespace-pre-line">{{ application.motivation }}</p>
            </section>

            <section v-if="application.answers.length" class="carte text-sm">
                <h2 class="mb-2 font-semibold">
                    Réponses aux questions de l'avis
                </h2>
                <dl class="space-y-2">
                    <div v-for="(a, i) in application.answers" :key="i">
                        <dt class="text-muted-foreground">{{ a.question }}</dt>
                        <dd class="whitespace-pre-line">{{ a.value }}</dd>
                    </div>
                </dl>
            </section>

            <section
                v-if="application.snapshot"
                class="carte space-y-3 text-sm"
            >
                <h2 class="font-semibold">Parcours déclaré</h2>
                <div v-if="application.snapshot.educations?.length">
                    <h3 class="text-muted-foreground">Diplômes</h3>
                    <ul class="list-disc pl-5">
                        <li
                            v-for="(e, i) in application.snapshot.educations"
                            :key="i"
                        >
                            {{ e.degree
                            }}<span v-if="e.field"> — {{ e.field }}</span
                            >, {{ e.institution
                            }}<span v-if="e.year"> ({{ e.year }})</span>
                        </li>
                    </ul>
                </div>
                <div v-if="application.snapshot.experiences?.length">
                    <h3 class="text-muted-foreground">Expériences</h3>
                    <ul class="list-disc pl-5">
                        <li
                            v-for="(e, i) in application.snapshot.experiences"
                            :key="i"
                        >
                            <strong>{{ e.title }}</strong>, {{ e.employer }} ({{
                                e.start_date
                            }}
                            → {{ e.end_date ?? 'en cours' }})<span
                                v-if="e.description"
                            >
                                : {{ e.description }}</span
                            >
                        </li>
                    </ul>
                </div>
                <div v-if="application.snapshot.languages?.length">
                    <h3 class="text-muted-foreground">Langues</h3>
                    <p>
                        {{
                            application.snapshot.languages
                                .map((l: any) => `${l.language} (${l.level})`)
                                .join(', ')
                        }}
                    </p>
                </div>
            </section>
        </div>

        <section class="carte space-y-3 text-sm" aria-labelledby="d-pieces">
            <h2 id="d-pieces" class="font-semibold">
                Pièces ({{ application.documents.length }})
            </h2>
            <ul class="flex flex-wrap gap-2">
                <li v-for="d in application.documents" :key="d.id">
                    <button
                        v-if="d.previewable"
                        type="button"
                        class="btn-secondaire btn-petit"
                        :class="{ 'ring-2 ring-ring': current?.id === d.id }"
                        :aria-pressed="current?.id === d.id"
                        @click="current = d"
                    >
                        {{ d.type_label }} : {{ d.name }}
                    </button>
                    <a v-else :href="d.url" class="btn-secondaire btn-petit"
                        >{{ d.type_label }} : {{ d.name }} (télécharger)</a
                    >
                </li>
                <li
                    v-if="!application.documents.length"
                    class="text-muted-foreground"
                >
                    Aucune pièce.
                </li>
            </ul>
            <div v-if="current" class="space-y-2">
                <img
                    v-if="current.mime.startsWith('image/')"
                    :src="current.url"
                    :alt="`${current.type_label} — ${current.name}`"
                    class="max-h-[75vh] w-full rounded border object-contain"
                />
                <iframe
                    v-else
                    :src="current.url"
                    :title="`${current.type_label} — ${current.name}`"
                    class="h-[75vh] w-full rounded border"
                />
                <a
                    :href="current.url"
                    target="_blank"
                    rel="noopener"
                    class="lien"
                    >Ouvrir dans un nouvel onglet</a
                >
            </div>
        </section>
    </div>
</template>
