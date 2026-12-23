<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FlashMessages from '@/components/app/FlashMessages.vue';

/** Mise en page légère du portail public et de l'espace candidat (mobile d'abord). */
defineProps<{ title?: string }>();

const candidate = computed(
    () => (usePage().props.auth as any)?.candidate ?? null,
);
const appName = computed(() => usePage().props.name as string);
</script>

<template>
    <Head v-if="title" :title="title" />
    <div class="theme-clair flex min-h-svh flex-col bg-white text-neutral-900">
        <a
            href="#contenu"
            class="sr-only focus:not-sr-only focus:absolute focus:m-2 focus:rounded focus:bg-white focus:p-2"
            >Aller au contenu</a
        >
        <header class="border-t-4 border-b border-t-[var(--psi-vert)] bg-white">
            <div
                class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3"
            >
                <Link
                    href="/"
                    class="flex items-center gap-3"
                    aria-label="Accueil — avis de recrutement"
                >
                    <img
                        src="/images/logo.png"
                        alt="PSI Bénin"
                        width="48"
                        height="48"
                        class="size-12"
                    />
                    <span class="hidden text-sm font-semibold sm:inline"
                        >Recrutement</span
                    >
                </Link>
                <nav
                    class="flex items-center gap-1 text-sm"
                    aria-label="Navigation principale"
                >
                    <Link
                        href="/"
                        class="rounded px-2 py-2 transition-colors duration-200 hover:bg-[var(--psi-fond-doux)] hover:text-[var(--psi-primaire)]"
                        >Avis</Link
                    >
                    <template v-if="candidate">
                        <Link
                            href="/candidat"
                            class="rounded px-2 py-2 transition-colors duration-200 hover:bg-[var(--psi-fond-doux)] hover:text-[var(--psi-primaire)]"
                            >Mon espace</Link
                        >
                        <Link
                            href="/candidat/deconnexion"
                            method="post"
                            as="button"
                            class="rounded px-2 py-2 transition-colors duration-200 hover:bg-[var(--psi-fond-doux)] hover:text-[var(--psi-primaire)]"
                            >Quitter</Link
                        >
                    </template>
                    <template v-else>
                        <Link
                            href="/candidat/connexion"
                            class="rounded px-2 py-2 transition-colors duration-200 hover:bg-[var(--psi-fond-doux)] hover:text-[var(--psi-primaire)]"
                            >Connexion</Link
                        >
                    </template>
                </nav>
            </div>
        </header>
        <main
            id="contenu"
            class="apparition mx-auto w-full max-w-5xl flex-1 space-y-4 px-4 py-6"
        >
            <FlashMessages />
            <slot />
        </main>
        <footer
            class="border-t bg-[var(--psi-fond-doux)] text-xs text-neutral-700"
        >
            <div class="mx-auto max-w-5xl space-y-1 px-4 py-4">
                <p>{{ appName }} — Cotonou, Bénin.</p>
                <p>
                    Vos données sont utilisées uniquement pour le recrutement,
                    conformément au Code du numérique du Bénin (APDP).
                    <Link href="/confidentialite" class="underline"
                        >Protection des données</Link
                    >
                </p>
                <p>Aucun frais n'est demandé aux candidats, à aucune étape.</p>
            </div>
        </footer>
    </div>
</template>
