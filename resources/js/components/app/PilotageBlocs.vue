<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import StatutBadge from '@/components/app/StatutBadge.vue';
import { note } from '@/lib/format';

/** Indicateurs de pilotage RH. `compact` : version résumée pour le tableau de bord. */
defineProps<{ stats: any; compact?: boolean }>();
</script>

<template>
    <section aria-labelledby="p-etapes">
        <h2 id="p-etapes" class="mb-3 text-base font-semibold">
            Avis en cours par étape
        </h2>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div v-for="s in stats.by_stage" :key="s.value" class="carte">
                <p class="font-serif text-4xl leading-none font-semibold">
                    {{ s.n }}
                </p>
                <p class="mt-2 text-xs font-medium text-muted-foreground">
                    {{ s.label }}
                </p>
            </div>
            <div class="carte">
                <p class="font-serif text-4xl leading-none font-semibold">
                    {{ stats.average_days ?? '—'
                    }}<span
                        v-if="stats.average_days !== null"
                        class="text-sm font-normal"
                    >
                        j</span
                    >
                </p>
                <p class="mt-2 text-xs font-medium text-muted-foreground">
                    Délai moyen de recrutement (publication → rapport validé, 12
                    mois)
                </p>
            </div>
        </div>
    </section>

    <section v-if="stats.late.length" class="carte" aria-labelledby="p-retard">
        <h2 id="p-retard" class="mb-3 text-base font-semibold">
            Évaluations en retard
        </h2>
        <ul class="divide-y divide-border text-sm">
            <li
                v-for="(l, i) in stats.late"
                :key="i"
                class="flex flex-wrap justify-between gap-2 py-1.5"
            >
                <span
                    ><strong>{{ l.member }}</strong> —
                    <Link
                        :href="`/interne/avis/${l.posting_id}/preselection`"
                        class="lien"
                        >{{ l.title }}</Link
                    ></span
                >
                <span
                    class="etiquette bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200"
                    >{{ l.pending }} dossier(s) sur {{ l.total }} à noter</span
                >
            </li>
        </ul>
    </section>

    <section class="carte" aria-labelledby="p-avis">
        <h2 id="p-avis" class="mb-3 text-base font-semibold">
            Candidatures par avis et par source
        </h2>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Avis</th>
                        <th>Étape</th>
                        <th>Clôture</th>
                        <th>Dossiers</th>
                        <th>En ligne</th>
                        <th>E-mail</th>
                        <th>Papier</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="p in compact
                            ? stats.postings.slice(0, 6)
                            : stats.postings"
                        :key="p.id"
                    >
                        <td>
                            <Link
                                :href="`/interne/avis/${p.id}`"
                                class="lien"
                                >{{ p.title }}</Link><br /><span
                                class="text-xs text-muted-foreground"
                                >{{ p.reference
                                }}<template v-if="p.department">
                                    · {{ p.department }}</template
                                ></span
                            >
                        </td>
                        <td>
                            <StatutBadge
                                :value="p.status"
                                :label="p.status_label"
                            />
                        </td>
                        <td>{{ p.closes_at ?? '—' }}</td>
                        <td class="font-semibold">{{ p.total }}</td>
                        <td>{{ p.sources.en_ligne }}</td>
                        <td>{{ p.sources.email }}</td>
                        <td>{{ p.sources.papier }}</td>
                    </tr>
                    <tr v-if="!stats.postings.length">
                        <td
                            colspan="7"
                            class="py-4 text-center text-muted-foreground"
                        >
                            Aucun avis en cours.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="carte" aria-labelledby="p-genre">
        <h2 id="p-genre" class="mb-3 text-base font-semibold">
            Taux de femmes à chaque étape (12 derniers mois)
        </h2>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Étape</th>
                        <th>Total</th>
                        <th>Femmes</th>
                        <th>Taux de femmes</th>
                        <th class="w-1/3">
                            <span class="sr-only">Graphique</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="g in stats.gender" :key="g.label">
                        <td>{{ g.label }}</td>
                        <td>{{ g.total }}</td>
                        <td>{{ g.femmes }}</td>
                        <td class="font-semibold">
                            {{ g.taux === null ? '—' : `${note(g.taux)} %` }}
                        </td>
                        <td>
                            <div
                                class="h-2 overflow-hidden rounded-full bg-muted"
                                aria-hidden="true"
                            >
                                <div
                                    class="h-2 rounded-full bg-[var(--psi-accent)] transition-[width] duration-700"
                                    :style="{ width: `${g.taux ?? 0}%` }"
                                />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
