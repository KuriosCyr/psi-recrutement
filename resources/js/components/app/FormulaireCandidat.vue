<script setup lang="ts">
/** Carte centrée pour les formulaires courts de l'espace candidat (connexion, inscription…). */
defineProps<{ title: string; intro?: string }>();
</script>

<template>
    <div class="mx-auto w-full max-w-md space-y-4">
        <div>
            <h1 class="text-xl font-semibold">{{ title }}</h1>
            <p v-if="intro" class="mt-1 text-sm text-neutral-600">
                {{ intro }}
            </p>
        </div>
        <slot />
    </div>
</template>
