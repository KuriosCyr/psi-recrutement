<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/** Connexion du personnel : panneau d'identité à gauche (grand écran), formulaire dans une carte. */
defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="grid min-h-svh bg-background lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]"
    >
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-[var(--psi-encre)] p-12 text-[var(--psi-sable)] lg:flex"
        >
            <Link href="/interne" class="flex items-center gap-3">
                <span
                    class="flex size-12 items-center justify-center rounded-xl bg-white"
                    ><img
                        src="/images/logo.png"
                        alt=""
                        width="40"
                        height="40"
                        class="size-10"
                /></span>
                <span class="font-serif text-xl font-semibold"
                    >Recrutement</span
                >
            </Link>
            <div class="apparition max-w-md space-y-5">
                <p
                    class="text-sm font-semibold tracking-[0.14em] text-[var(--psi-accent)] uppercase"
                >
                    Espace du personnel
                </p>
                <p class="font-serif text-5xl leading-[1.05] font-semibold">
                    Recruter avec rigueur, et en toute transparence.
                </p>
                <p class="text-base leading-relaxed text-[#cfc4b2]">
                    Demandes, avis, comités, épreuves et décisions : tout le
                    recrutement de PSI Bénin au même endroit, tracé de bout en
                    bout.
                </p>
            </div>
            <div class="flex gap-2" aria-hidden="true">
                <span
                    class="h-1.5 w-16 rounded-full bg-[var(--psi-vert)]"
                ></span>
                <span
                    class="h-1.5 w-8 rounded-full bg-[var(--psi-accent)]"
                ></span>
            </div>
        </aside>

        <div class="flex items-center justify-center p-6 md:p-10">
            <div
                class="apparition w-full max-w-md space-y-7 rounded-2xl border border-border bg-card p-7 sm:p-9"
            >
                <Link
                    href="/interne"
                    class="flex items-center gap-3 lg:hidden"
                    aria-label="Recrutement PSI Bénin"
                >
                    <img
                        src="/images/logo.png"
                        alt=""
                        width="44"
                        height="44"
                        class="size-11 rounded-md bg-white p-0.5"
                    />
                    <span class="font-serif text-lg font-semibold"
                        >Recrutement</span
                    >
                </Link>
                <div class="space-y-2">
                    <h1 class="text-3xl leading-tight font-semibold">
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
