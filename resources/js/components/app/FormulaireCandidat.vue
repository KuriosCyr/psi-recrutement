<script setup lang="ts">
/** Carte centrée pour les formulaires courts de l'espace candidat (connexion, inscription…). */
defineProps<{ title: string; intro?: string }>();
</script>

<template>
    <div
        class="mx-auto w-full max-w-md space-y-5 rounded-2xl border border-[var(--psi-trait)] bg-white p-6 sm:p-8"
    >
        <div class="space-y-2">
            <h1 class="text-3xl leading-tight font-semibold">{{ title }}</h1>
            <p v-if="intro" class="text-sm leading-relaxed text-neutral-700">
                {{ intro }}
            </p>
        </div>
        <slot />
    </div>
</template>
