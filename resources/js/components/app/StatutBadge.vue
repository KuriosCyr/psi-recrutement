<script setup lang="ts">
/** Étiquette colorée pour les statuts (demandes, avis, dossiers). La couleur double toujours un libellé écrit. */
defineProps<{ value: string; label: string }>();

const tones: Record<string, string> = {
    brouillon: 'bg-neutral-200 text-neutral-800',
    soumise: 'bg-amber-100 text-amber-900',
    validee: 'bg-green-100 text-green-900',
    rejetee: 'bg-red-100 text-red-900',
    publie: 'bg-green-100 text-green-900',
    cloture: 'bg-amber-100 text-amber-900',
    preselection: 'bg-blue-100 text-blue-900',
    epreuves: 'bg-blue-100 text-blue-900',
    deliberation: 'bg-indigo-100 text-indigo-900',
    termine: 'bg-neutral-800 text-white',
    annule: 'bg-red-100 text-red-900',
    recue: 'bg-neutral-200 text-neutral-800',
    en_examen: 'bg-blue-100 text-blue-900',
    en_cours: 'bg-blue-100 text-blue-900',
    ecarte: 'bg-red-100 text-red-900',
    preselectionne: 'bg-teal-100 text-teal-900',
    convoque: 'bg-indigo-100 text-indigo-900',
    retenu: 'bg-green-100 text-green-900',
    reserve: 'bg-amber-100 text-amber-900',
    non_retenu: 'bg-red-100 text-red-900',
    desiste: 'bg-neutral-200 text-neutral-700',
    clos: 'bg-neutral-200 text-neutral-700',
};
</script>

<template>
    <span class="etiquette" :class="tones[value] ?? ''">{{ label }}</span>
</template>
