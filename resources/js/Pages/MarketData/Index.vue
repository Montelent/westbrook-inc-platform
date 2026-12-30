<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Instrument = {
    uuid: string; symbol: string; name: string; asset_class: string; venue: string | null;
    quote_currency: { code: string; name: string };
};
type Observation = {
    uuid: string; provider_code: string; last_price: string | null; bid_price: string | null;
    ask_price: string | null; quote_currency_code: string; observed_at: string;
    quality_status: string; freshness: { status: 'fresh' | 'stale'; age_seconds: number; threshold_minutes: number }; review: { decision: string; note: string; reviewed_at: string } | null; instrument: { symbol: string; name: string };
};
const props = defineProps<{
    instruments: { data: Instrument[]; links: Array<{ url: string | null; label: string; active: boolean }> };
    observations: Observation[];
    permissions: { ingest: boolean; manageInstruments: boolean; review: boolean };
}>();
const instrument = useForm({
    symbol: '', name: '', asset_class: 'equity', venue: '', quote_currency_code: 'USD', provider_symbol: '',
});
const submitInstrument = () => instrument.post('/market-data/instruments');
const reviewForm = useForm({ decision: 'accept', note: '' });
const submitReview = (uuid: string, decision: 'accept' | 'quarantine') => {
    reviewForm.decision = decision;
    reviewForm.post(`/market-data/observations/${uuid}/review`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Market data foundation" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl">
            <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
            <h1 class="mt-4 text-3xl font-semibold">Market data</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-400">
                Read-only instrument registry and timestamped provider observations. Values are unreviewed reference data, not official valuations or trading instructions.
            </p>

            <section v-if="permissions.manageInstruments" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Register instrument</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submitInstrument">
                    <input v-model="instrument.symbol" required maxlength="40" placeholder="Symbol e.g. AAPL" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <input v-model="instrument.name" required maxlength="180" placeholder="Instrument name" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <select v-model="instrument.asset_class" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                        <option v-for="item in ['equity','fund','bond','index','fx_pair','commodity','crypto','other']" :key="item" :value="item">{{ item }}</option>
                    </select>
                    <input v-model="instrument.venue" maxlength="80" placeholder="Venue (optional)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <input v-model="instrument.quote_currency_code" required minlength="3" maxlength="3" placeholder="Quote currency" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 uppercase" />
                    <input v-model="instrument.provider_symbol" maxlength="100" placeholder="Provider symbol (optional)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <button :disabled="instrument.processing" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium disabled:opacity-50">Register instrument</button>
                </form>
                <p v-if="instrument.errors.symbol" class="mt-2 text-sm text-rose-300">{{ instrument.errors.symbol }}</p>
            </section>

            <section class="mt-8">
                <h2 class="text-xl font-semibold">Instrument register</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-800">
                    <table class="w-full min-w-[650px] text-left text-sm">
                        <thead class="bg-slate-900 text-slate-400"><tr><th class="p-3">Symbol</th><th class="p-3">Name</th><th class="p-3">Class</th><th class="p-3">Venue</th><th class="p-3">Quote currency</th></tr></thead>
                        <tbody>
                            <tr v-for="item in instruments.data" :key="item.uuid" class="border-t border-slate-800">
                                <td class="p-3 font-semibold">{{ item.symbol }}</td><td class="p-3">{{ item.name }}</td><td class="p-3">{{ item.asset_class }}</td><td class="p-3">{{ item.venue || '—' }}</td><td class="p-3">{{ item.quote_currency.code }}</td>
                            </tr>
                            <tr v-if="!instruments.data.length"><td colspan="5" class="p-4 text-slate-400">No instruments registered yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mt-8">
                <h2 class="text-xl font-semibold">Latest observations</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-800">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-slate-900 text-slate-400"><tr><th class="p-3">Instrument</th><th class="p-3">Provider</th><th class="p-3">Last</th><th class="p-3">Bid / ask</th><th class="p-3">Observed at</th><th class="p-3">Freshness</th><th class="p-3">Quality</th><th class="p-3">Review</th></tr></thead>
                        <tbody>
                            <tr v-for="item in observations" :key="item.uuid" class="border-t border-slate-800">
                                <td class="p-3">{{ item.instrument.symbol }} · {{ item.instrument.name }}</td><td class="p-3">{{ item.provider_code }}</td><td class="p-3">{{ item.last_price ?? '—' }} {{ item.quote_currency_code }}</td><td class="p-3">{{ item.bid_price ?? '—' }} / {{ item.ask_price ?? '—' }}</td><td class="p-3">{{ item.observed_at }}</td><td class="p-3"><span :class="item.freshness.status === 'fresh' ? 'text-emerald-300' : 'text-amber-300'">{{ item.freshness.status }} · {{ Math.floor(item.freshness.age_seconds / 60) }}m</span></td><td class="p-3">{{ item.review?.decision ?? 'unreviewed' }}</td><td class="p-3"><div v-if="permissions.review && !item.review" class="flex min-w-56 flex-col gap-2"><input v-model="reviewForm.note" placeholder="Review reason (8+ chars)" maxlength="1000" class="rounded border border-slate-700 bg-slate-950 px-2 py-1" /><div class="flex gap-2"><button type="button" @click="submitReview(item.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1 text-xs">Accept</button><button type="button" @click="submitReview(item.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1 text-xs">Quarantine</button></div></div><span v-else class="text-slate-400">{{ item.review?.reviewed_at ?? 'Pending' }}</span></td>
                            </tr>
                            <tr v-if="!observations.length"><td colspan="8" class="p-4 text-slate-400">No market observations recorded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</template>
