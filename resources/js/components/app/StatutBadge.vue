<script setup lang="ts">
/** Étiquette colorée pour les statuts (demandes, avis, dossiers). La couleur double toujours un libellé écrit. */
defineProps<{ value: string; label: string }>();

const tones: Record<string, string> = {
    brouillon: 'bg-neutral-200 text-neutral-800',
    soumise:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    validee: 'bg-lime-100 text-lime-900 dark:bg-lime-500/15 dark:text-lime-200',
    rejetee: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
    publie: 'bg-lime-100 text-lime-900 dark:bg-lime-500/15 dark:text-lime-200',
    cloture:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    preselection:
        'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-200',
    epreuves: 'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-200',
    deliberation:
        'bg-indigo-100 text-indigo-900 dark:bg-indigo-500/15 dark:text-indigo-200',
    termine: 'bg-neutral-900 text-neutral-50',
    annule: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
    recue: 'bg-neutral-200 text-neutral-800',
    en_examen: 'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-200',
    en_cours: 'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-200',
    ecarte: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
    preselectionne:
        'bg-teal-100 text-teal-900 dark:bg-teal-500/15 dark:text-teal-200',
    convoque:
        'bg-indigo-100 text-indigo-900 dark:bg-indigo-500/15 dark:text-indigo-200',
    retenu: 'bg-lime-100 text-lime-900 dark:bg-lime-500/15 dark:text-lime-200',
    reserve:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    non_retenu: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
    desiste: 'bg-neutral-200 text-neutral-700',
    clos: 'bg-neutral-200 text-neutral-700',
};
</script>

<template>
    <span class="etiquette" :class="tones[value] ?? ''">{{ label }}</span>
</template>
