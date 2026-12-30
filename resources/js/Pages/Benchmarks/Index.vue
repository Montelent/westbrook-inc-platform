<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Review = { decision: string; note: string; reviewed_at: string } | null;
type Observation = {
    uuid: string; as_of_date: string; index_level: string; source_type: string;
    source_reference: string; review: Review;
};
type Benchmark = {
    uuid: string; benchmark_code: string; name: string; benchmark_type: string; status: string;
    provider_name: string | null; methodology_reference: string | null;
    currency: { code: string; name: string }; observations: Observation[];
};
const props = defineProps<{
    benchmarks: Benchmark[];
    currencies: Array<{ code: string; name: string }>;
    permissions: { manage: boolean; record: boolean; review: boolean };
}>();
const benchmarkForm = useForm({
    benchmark_code: '', name: '', benchmark_type: 'equity_index', currency_code: 'USD',
    provider_name: '', methodology_reference: '',
});
const observationForm = useForm({
    as_of_date: new Date().toISOString().slice(0, 10), index_level: '',
    source_type: 'published_reference', source_reference: '', payload_hash: '',
});
const reviewForm = useForm({ decision: 'accept', note: '' });
function createBenchmark() { benchmarkForm.post('/benchmarks'); }
function recordObservation(uuid: string) {
    observationForm.post('/benchmarks/' + uuid + '/observations', { preserveScroll: true });
}
function reviewObservation(uuid: string, decision: 'accept' | 'quarantine') {
    reviewForm.decision = decision;
    reviewForm.post('/benchmark-observations/' + uuid + '/review', { preserveScroll: true });
}
</script>

<template>
    <Head title="Benchmark references" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Benchmark reference register</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Maintain benchmark definitions and source observations with independent review. This foundation does not calculate benchmark returns, portfolio attribution or relative performance.</p>
            </header>

            <section v-if="permissions.manage" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Register benchmark</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="createBenchmark">
                    <input v-model="benchmarkForm.benchmark_code" required maxlength="64" placeholder="Benchmark code" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <input v-model="benchmarkForm.name" required maxlength="180" placeholder="Benchmark name" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <select v-model="benchmarkForm.benchmark_type" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option value="equity_index">Equity index</option><option value="fixed_income_index">Fixed income index</option><option value="commodity_index">Commodity index</option><option value="currency_index">Currency index</option><option value="custom">Custom</option></select>
                    <select v-model="benchmarkForm.currency_code" required class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option></select>
                    <input v-model="benchmarkForm.provider_name" maxlength="160" placeholder="Provider / publisher (optional)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <input v-model="benchmarkForm.methodology_reference" maxlength="255" placeholder="Methodology reference (optional)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <button :disabled="benchmarkForm.processing" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold disabled:opacity-50">Create benchmark</button>
                </form>
            </section>

            <section class="space-y-4">
                <article v-for="benchmark in benchmarks" :key="benchmark.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><p class="font-mono text-xs text-indigo-300">{{ benchmark.benchmark_code }}</p><h2 class="mt-1 text-xl font-semibold">{{ benchmark.name }}</h2><p class="mt-1 text-xs text-slate-400">{{ benchmark.benchmark_type.replaceAll('_', ' ') }} · {{ benchmark.currency.code }} · {{ benchmark.provider_name || 'Source not specified' }}</p><p v-if="benchmark.methodology_reference" class="mt-1 text-xs text-slate-500">Methodology: {{ benchmark.methodology_reference }}</p></div>
                        <span class="rounded-full border border-slate-700 px-3 py-1 text-xs">{{ benchmark.status }}</span>
                    </div>

                    <form v-if="permissions.record && benchmark.status === 'active'" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="recordObservation(benchmark.uuid)">
                        <input v-model="observationForm.as_of_date" type="date" required :max="new Date().toISOString().slice(0, 10)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="observationForm.index_level" type="number" min="0.000000000001" step="0.000000000001" required placeholder="Index level" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <select v-model="observationForm.source_type" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option value="published_reference">Published reference</option><option value="provider">Provider</option><option value="manual">Manual</option></select>
                        <input v-model="observationForm.source_reference" required maxlength="180" placeholder="Source reference" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="observationForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 payload hash" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <button :disabled="observationForm.processing" class="rounded-lg border border-emerald-700 px-4 py-2 text-sm font-semibold text-emerald-300 disabled:opacity-50">Record observation</button>
                    </form>

                    <div class="mt-5">
                        <h3 class="mb-2 text-sm font-semibold">Recent benchmark observations</h3>
                        <div v-for="observation in benchmark.observations" :key="observation.uuid" class="border-t border-slate-800 py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2"><p class="text-sm"><span class="font-medium">{{ observation.as_of_date }}</span> · <span class="font-mono">{{ observation.index_level }}</span></p><span class="text-xs text-slate-400">{{ observation.review?.decision || 'unreviewed' }}</span></div>
                            <p class="mt-1 text-xs text-slate-500">{{ observation.source_type.replaceAll('_', ' ') }} · {{ observation.source_reference }}</p>
                            <div v-if="!observation.review && permissions.review" class="mt-2 flex flex-wrap items-center gap-2"><input v-model="reviewForm.note" maxlength="1000" placeholder="Independent review reason (8+ chars)" class="min-w-56 flex-1 rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs" /><button type="button" @click="reviewObservation(observation.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1 text-xs">Accept</button><button type="button" @click="reviewObservation(observation.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1 text-xs">Quarantine</button></div>
                            <p v-if="observation.review?.note" class="mt-1 text-xs text-slate-500">{{ observation.review.note }}</p>
                        </div>
                        <p v-if="!benchmark.observations.length" class="text-xs text-slate-500">No benchmark observations have been recorded.</p>
                    </div>
                </article>
                <p v-if="!benchmarks.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-400">No benchmark references are registered.</p>
            </section>
        </div>
    </main>
</template>
