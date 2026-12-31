<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
</script>
<template>
    <Head title="Management workspace" />
    <main class="min-h-screen bg-slate-950 p-8 text-slate-100">
        <h1 class="text-3xl font-semibold">Management workspace</h1>
        <p class="mt-3 text-slate-400">Access-controlled management area.</p>
        <a href="/notifications" class="mt-4 inline-flex rounded border border-emerald-800 px-4 py-2 text-sm text-emerald-300">Notifications</a>
        <nav class="mt-6 flex flex-wrap gap-3">
            <a href="/portfolio-cash" class="rounded-lg border border-emerald-800 bg-slate-900 px-4 py-3 text-sm text-emerald-300 hover:border-emerald-500">Portfolio cash accounts</a>
            <a href="/investor/organisations" class="rounded-lg border border-cyan-800 bg-slate-900 px-4 py-3 text-sm text-cyan-300 hover:border-cyan-500">Institutional organisations</a>\n            <a href="/investor/organisation-control" class="rounded-lg border border-violet-800 bg-slate-900 px-4 py-3 text-sm text-violet-300 hover:border-violet-500">Ownership and control</a>
            <a href="/investor/organisation-evidence" class="rounded-lg border border-amber-800 bg-slate-900 px-4 py-3 text-sm text-amber-300 hover:border-amber-500">Organisation evidence</a>
            <a href="/market-calendar" class="rounded-lg border border-cyan-800 bg-slate-900 px-4 py-3 text-sm text-cyan-300 hover:border-cyan-500">Market calendar</a>
            <a href="/financial-intelligence" class="rounded-lg border border-emerald-800 bg-slate-900 px-4 py-3 text-sm text-emerald-300 hover:border-emerald-500">Financial intelligence</a>
            <a href="/trading/compliance-clearances" class="rounded-lg border border-amber-800 bg-slate-900 px-4 py-3 text-sm text-amber-300 hover:border-amber-500">Trade compliance clearances</a>
            <a href="/trading/operations" class="rounded-lg border border-cyan-800 bg-slate-900 px-4 py-3 text-sm text-cyan-300 hover:border-cyan-500">Trading operations dashboard</a>
            <a href="/trading/exports" class="rounded-lg border border-indigo-800 bg-slate-900 px-4 py-3 text-sm text-indigo-300 hover:border-indigo-500">Trading audit exports</a>
            <a href="/trading/exceptions" class="rounded-lg border border-rose-800 bg-slate-900 px-4 py-3 text-sm text-rose-300 hover:border-rose-500">Trading operations exceptions</a>
            <a href="/trading/orders" class="rounded-lg border border-indigo-800 bg-slate-900 px-4 py-3 text-sm text-indigo-300 hover:border-indigo-500">Trade order review</a>
            <a href="/benchmarks" class="rounded-lg border border-cyan-800 bg-slate-900 px-4 py-3 text-sm text-cyan-300 hover:border-cyan-500">Benchmark references</a>
            <a href="/portfolios" class="rounded-lg border border-indigo-800 bg-slate-900 px-4 py-3 text-sm text-indigo-300 hover:border-indigo-500">Investment portfolios</a>\n            <a href="/market-data" class="rounded-lg border border-cyan-800 bg-slate-900 px-4 py-3 text-sm text-cyan-300 hover:border-cyan-500">Market data</a>
            <a href="/risk" class="rounded-lg border border-emerald-800 bg-slate-900 px-4 py-3 text-sm text-emerald-300 hover:border-emerald-500">Risk controls & observations</a>
            <a href="/compliance" class="rounded-lg border border-emerald-800 bg-slate-900 px-4 py-3 text-sm text-emerald-300 hover:border-emerald-500">Compliance case management</a>
            <a href="/investor" class="rounded-lg border border-indigo-800 bg-slate-900 px-4 py-3 text-sm text-indigo-300 hover:border-indigo-500">Investor account management</a>
                    <a href="/finance/currency-rates" class="rounded-lg border border-emerald-800 bg-slate-900 px-4 py-3 text-sm text-emerald-300 hover:border-emerald-500">FX reference-rate review</a>
        </nav>
    </main>
</template>
