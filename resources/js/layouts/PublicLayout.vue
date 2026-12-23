<script setup lang="ts">
import '@fontsource-variable/fraunces';
import '@fontsource-variable/inter';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FlashMessages from '@/components/app/FlashMessages.vue';

/** Mise en page du portail public et de l'espace candidat (mobile d'abord, style éditorial). */
defineProps<{ title?: string }>();

const page = usePage();
const candidate = computed(() => (page.props.auth as any)?.candidate ?? null);
const appName = computed(() => page.props.name as string);

const path = computed(() => page.url.split('?')[0]);
const onAvis = computed(
    () => path.value === '/' || path.value.startsWith('/avis'),
);
const onEspace = computed(
    () =>
        path.value.startsWith('/candidat') &&
        !path.value.startsWith('/candidat/connexion'),
);

const lienNav =
    'border-b-2 py-2.5 transition-colors duration-200 hover:border-[var(--psi-accent)] hover:text-[var(--psi-encre)]';
const actif = (on: boolean) =>
    on
        ? `${lienNav} border-[var(--psi-accent)] text-[var(--psi-encre)]`
        : `${lienNav} border-transparent text-neutral-700`;
</script>

<template>
    <Head v-if="title" :title="title" />
    <div
        class="theme-clair flex min-h-svh flex-col bg-[var(--psi-sable)] text-[var(--psi-encre)]"
    >
        <a
            href="#contenu"
            class="sr-only focus:not-sr-only focus:absolute focus:m-2 focus:rounded focus:bg-white focus:p-2"
            >Aller au contenu</a
        >
        <header class="border-b border-[var(--psi-trait)]">
            <div
                class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-4"
            >
                <Link
                    href="/"
                    class="flex items-center gap-3"
                    aria-label="Accueil — avis de recrutement"
                >
                    <img
                        src="/images/logo.png"
                        alt="PSI Bénin"
                        width="46"
                        height="46"
                        class="size-[46px]"
                    />
                    <span
                        class="titre-serif hidden text-xl font-semibold sm:inline"
                        >Recrutement</span
                    >
                </Link>
                <nav
                    class="flex items-center gap-5 text-[15px] font-medium sm:gap-6"
                    aria-label="Navigation principale"
                >
                    <Link
                        href="/"
                        :class="actif(onAvis)"
                        :aria-current="onAvis ? 'page' : undefined"
                        >Avis</Link
                    >
                    <template v-if="candidate">
                        <Link
                            href="/candidat"
                            :class="actif(onEspace)"
                            :aria-current="onEspace ? 'page' : undefined"
                            >Mon espace</Link
                        >
                        <Link
                            href="/candidat/deconnexion"
                            method="post"
                            as="button"
                            class="btn-secondaire"
                            >Quitter</Link
                        >
                    </template>
                    <template v-else>
                        <Link href="/candidat/connexion" class="btn-primaire"
                            >Connexion</Link
                        >
                    </template>
                </nav>
            </div>
        </header>
        <main
            id="contenu"
            class="apparition mx-auto w-full max-w-5xl flex-1 space-y-6 px-4 py-8 sm:py-10"
        >
            <FlashMessages />
            <slot />
        </main>
        <footer class="border-t border-[var(--psi-trait)]">
            <div
                class="mx-auto flex max-w-5xl flex-wrap justify-between gap-x-10 gap-y-3 px-4 py-8 text-sm leading-relaxed text-neutral-700"
            >
                <div class="max-w-2xl space-y-1">
                    <p
                        class="titre-serif text-lg font-semibold text-[var(--psi-encre)]"
                    >
                        {{ appName }} — Cotonou, Bénin
                    </p>
                    <p>
                        Vos données sont utilisées uniquement pour le
                        recrutement, conformément au Code du numérique du Bénin
                        (APDP).
                        <Link href="/confidentialite" class="lien"
                            >Protection des données</Link
                        >
                    </p>
                </div>
                <p class="max-w-xs font-semibold text-neutral-800">
                    Aucun frais n'est demandé aux candidats, à aucune étape.
                </p>
            </div>
        </footer>
    </div>
</template>
