<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

const today = new Date().toISOString().slice(0, 10);
const start = new Date();
start.setDate(start.getDate() - 30);
const form = useForm({ from: start.toISOString().slice(0, 10), to: today });
function download(type: 'orders' | 'settlements' | 'statements' | 'exceptions') {
    if (!form.from || !form.to || form.from > form.to) return;
    const query = new URLSearchParams({ from: form.from, to: form.to });
    window.location.href = '/trading/exports/' + type + '?' + query.toString();
}
</script>

<template>
    <Head title="Trading audit exports" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-5xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Trading audit exports</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Download date-bounded CSV extracts of internal order, settlement, statement-matching and operations-exception records. Every export is logged in the governance audit trail.</p>
            </header>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Export period</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs text-slate-400">From<input v-model="form.from" type="date" required class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100" /></label>
                    <label class="text-xs text-slate-400">To<input v-model="form.to" type="date" required class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100" /></label>
                </div>
                <p class="mt-2 text-xs text-slate-500">Maximum period: 366 days. Exports are streamed directly and are not stored as public files.</p>
            </section>

            <section class="grid gap-3 sm:grid-cols-2">
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Trade orders</h2><p class="mt-1 text-sm text-slate-400">Order instructions, mandate scope, status, reviewer and latest pre-trade assessment outcomes.</p><button @click="download('orders')" :disabled="!form.from || !form.to || form.from > form.to" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm disabled:opacity-40">Export orders CSV</button></article>
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Settlements</h2><p class="mt-1 text-sm text-slate-400">External settlement reports, gross/fee/net amounts and independent review details.</p><button @click="download('settlements')" :disabled="!form.from || !form.to || form.from > form.to" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm disabled:opacity-40">Export settlements CSV</button></article>
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Statement matches</h2><p class="mt-1 text-sm text-slate-400">Official broker/custodian statement comparisons, mismatch reasons and reviewer decisions.</p><button @click="download('statements')" :disabled="!form.from || !form.to || form.from > form.to" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm disabled:opacity-40">Export statement matches CSV</button></article>
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Operations exceptions</h2><p class="mt-1 text-sm text-slate-400">Blocked controls, failed settlements, quarantined evidence, assignments and resolution notes.</p><button @click="download('exceptions')" :disabled="!form.from || !form.to || form.from > form.to" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm disabled:opacity-40">Export exceptions CSV</button></article>
            </section>
            <p class="text-xs text-slate-500">Exports use spreadsheet-formula-safe text fields and exclude full bank account numbers, payment credentials and authentication secrets. Handle downloaded files according to the organisation's confidential-data retention policy.</p>
        </div>
    </main>
</template>
