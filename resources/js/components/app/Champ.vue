<script setup lang="ts">
/** Champ de formulaire accessible : libellé, aide, message d'erreur. */
defineProps<{
    label: string;
    id: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();
</script>

<template>
    <div class="grid gap-1.5">
        <label :for="id" class="text-sm font-medium">
            {{ label }}
            <span
                v-if="required"
                class="text-red-700 dark:text-red-300"
                aria-hidden="true"
                >*</span
            >
        </label>
        <slot />
        <p v-if="hint" :id="`${id}-aide`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-erreur`"
            role="alert"
            class="text-sm text-red-700 dark:text-red-300"
        >
            {{ error }}
        </p>
    </div>
</template>
