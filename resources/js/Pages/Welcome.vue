<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Institutional Financial Platform" />
    <main class="min-h-screen bg-slate-950 text-slate-100">
        <section class="mx-auto flex min-h-screen max-w-7xl flex-col justify-center px-6 py-24">
            <p class="text-xs font-semibold uppercase tracking-[0.35em] text-amber-300">WESTBROOK INC.</p>
            <h1 class="mt-8 max-w-4xl text-4xl font-semibold tracking-tight sm:text-6xl">
                Institutional financial analytics and investment management.
            </h1>
            <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-300">
                A secure platform foundation for portfolio intelligence, operational oversight,
                risk management and investor services.
            </p>
            <div class="mt-10 flex flex-wrap items-center gap-4"><a href="/investment-projection" class="rounded-lg border border-emerald-700 px-5 py-3 text-sm font-semibold text-emerald-300 hover:bg-emerald-950">Try the hypothetical investment calculator</a><a href="/login" class="text-sm text-slate-300 hover:text-white">Investor / staff sign in →</a></div>
            <p class="mt-12 text-sm text-slate-500">Platform foundation · Not configured for live operations</p>
        </section>
    </main>
</template>