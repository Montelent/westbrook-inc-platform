<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Currency = { code: string; name: string; minor_units: number };
type Rate = {
    uuid: string; base_currency_code: string; quote_currency_code: string; rate: string; effective_at: string;
    source_type: string; source_reference: string; source_note: string; status: string; update_note: string | null;
    review_note: string | null; creator?: { id: number; name: string }; reviewer?: { name: string };
    base_currency?: Currency; quote_currency?: Currency;
};
const props = defineProps<{
    rates: Rate[];
    currencies: Currency[];
    filters: { base_currency_code?: string | null; quote_currency_code?: string | null; status?: string | null; from?: string | null; to?: string | null };
    permissions: { create: boolean; submit: boolean; review: boolean };
    currentUserId: number;
}>();
const form = useForm({
    base_currency_code: 'NGN',
    quote_currency_code: 'USD',
    rate: '',
    effective_at: '',
    source_type: 'published_reference',
    source_reference: '',
    source_note: '',
    update_note: '',
});
const editingUuid = ref('');
const filters = useForm({
    base_currency_code: props.filters.base_currency_code || '',
    quote_currency_code: props.filters.quote_currency_code || '',
    status: props.filters.status || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});
function resetEditor() {
    form.reset();
    form.base_currency_code = props.currencies.some((currency) => currency.code === 'NGN') ? 'NGN' : (props.currencies[0]?.code || '');
    form.quote_currency_code = props.currencies.some((currency) => currency.code === 'USD') ? 'USD' : (props.currencies[1]?.code || '');
    editingUuid.value = '';
}
function saveRate() {
    if (editingUuid.value) {
        form.put('/finance/currency-rates/' + editingUuid.value + '/draft', { preserveScroll: true, onSuccess: resetEditor });
        return;
    }
    form.post('/finance/currency-rates', { preserveScroll: true, onSuccess: resetEditor });
}
function editDraft(rate: Rate) {
    editingUuid.value = rate.uuid;
    form.base_currency_code = rate.base_currency_code;
    form.quote_currency_code = rate.quote_currency_code;
    form.rate = rate.rate;
    form.effective_at = rate.effective_at.slice(0, 16);
    form.source_type = rate.source_type;
    form.source_reference = rate.source_reference;
    form.source_note = rate.source_note;
    form.update_note = '';
}
function submitRate(uuid: string) {
    if (window.confirm('Submit this FX reference observation for independent review? It will become read-only.')) {
        router.post('/finance/currency-rates/' + uuid + '/submit', {}, { preserveScroll: true });
    }
}
function reviewRate(uuid: string, decision: 'verify' | 'reject') {
    const note = window.prompt('Enter the independent source review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/finance/currency-rates/' + uuid + '/review', { decision, note }, { preserveScroll: true });
}
function applyFilters() { router.get('/finance/currency-rates', filters.data(), { preserveState: true, preserveScroll: true }); }
function clearFilters() { filters.reset(); router.get('/finance/currency-rates', {}, { preserveState: true, preserveScroll: true }); }
function humanize(value: string) { return value.replaceAll('_', ' '); }
</script>

<template>
    <Head title="FX reference rates" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/finance" class="text-xs text-emerald-300 hover:underline">← Finance control centre</a>
                <p class="mt-4 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Phase 2 · Step 17</p>
                <h1 class="mt-2 text-3xl font-semibold">FX reference-rate register</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Manually sourced, independently reviewed exchange-rate observations with effective timestamps and source references.</p>
                <div class="mt-3 rounded-lg border border-amber-900/70 bg-amber-950/30 p-3 text-xs text-amber-200">
                    Reference data only. The stored rate means one unit of the base currency equals the recorded number of quote-currency units. Verified rates are not automatically used for accounting, valuation, investor reporting or settlement. No conversion or FX gain/loss calculation occurs here.
                </div>
            </header>

            <section v-if="permissions.create" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-semibold">{{ editingUuid ? 'Update FX rate draft' : 'Record an FX reference rate' }}</h2><p class="mt-1 text-xs text-slate-400">Enter the rate exactly as stated by the cited source.</p></div><button v-if="editingUuid" @click="resetEditor" type="button" class="text-xs text-slate-400">Cancel editing</button></div>
                <form class="mt-4 grid gap-3 md:grid-cols-2 lg:grid-cols-3" @submit.prevent="saveRate">
                    <label class="text-xs text-slate-400">Base currency<select v-model="form.base_currency_code" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option></select></label>
                    <label class="text-xs text-slate-400">Quote currency<select v-model="form.quote_currency_code" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option></select></label>
                    <label class="text-xs text-slate-400">Rate (1 base = quote units)<input v-model="form.rate" inputmode="decimal" required placeholder="e.g. 1540.250000000000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm tabular-nums" /></label>
                    <label class="text-xs text-slate-400">Effective date and time<input v-model="form.effective_at" type="datetime-local" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Source type<select v-model="form.source_type" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="published_reference">Published reference</option><option value="bank_quote">Bank quote</option><option value="broker_quote">Broker quote</option><option value="manual_other">Other manual source</option></select></label>
                    <label class="text-xs text-slate-400">Source reference<input v-model="form.source_reference" required maxlength="255" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" placeholder="Source publication, quote or document ID" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2 lg:col-span-3">Source description<textarea v-model="form.source_note" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label v-if="editingUuid" class="text-xs text-slate-400 md:col-span-2 lg:col-span-3">Draft update reason<textarea v-model="form.update_note" required minlength="8" maxlength="500" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <div class="flex justify-end md:col-span-2 lg:col-span-3"><button :disabled="form.processing" class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">{{ editingUuid ? 'Save draft changes' : 'Save rate draft' }}</button></div>
                </form>
            </section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Exchange-rate history</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="applyFilters">
                    <label class="text-xs text-slate-400">Base<select v-model="filters.base_currency_code" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }}</option></select></label>
                    <label class="text-xs text-slate-400">Quote<select v-model="filters.quote_currency_code" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }}</option></select></label>
                    <label class="text-xs text-slate-400">Status<select v-model="filters.status" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All statuses</option><option value="draft">Draft</option><option value="in_review">In review</option><option value="verified">Verified</option><option value="rejected">Rejected</option></select></label>
                    <label class="text-xs text-slate-400">Effective from<input v-model="filters.from" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Effective to<input v-model="filters.to" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <div class="flex gap-2 sm:col-span-2 lg:col-span-5"><button class="rounded bg-emerald-400 px-4 py-2 text-xs font-semibold text-slate-950">Apply filters</button><button type="button" @click="clearFilters" class="rounded border border-slate-700 px-4 py-2 text-xs">Clear</button></div>
                </form>
                <div class="mt-5 space-y-3">
                    <article v-for="item in rates" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="font-semibold tabular-nums">1 {{ item.base_currency_code }} = {{ item.rate }} {{ item.quote_currency_code }}</p><p class="mt-1 text-xs text-slate-400">{{ item.base_currency?.name }} → {{ item.quote_currency?.name }} · Effective {{ item.effective_at }}</p></div>
                            <span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ humanize(item.status) }}</span>
                        </div>
                        <div class="mt-3 grid gap-2 text-xs text-slate-400 sm:grid-cols-2 lg:grid-cols-4"><p>Source: {{ humanize(item.source_type) }}</p><p>Reference: {{ item.source_reference }}</p><p>Maker: {{ item.creator?.name }}</p><p>Reviewer: {{ item.reviewer?.name || '—' }}</p></div>
                        <p class="mt-2 text-sm text-slate-300">{{ item.source_note }}</p>
                        <p v-if="item.review_note" class="mt-2 text-xs text-amber-300">Review: {{ item.review_note }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button v-if="permissions.create && item.status === 'draft' && item.creator?.id === currentUserId" @click="editDraft(item)" class="rounded border border-slate-700 px-3 py-1.5 text-xs">Edit draft</button>
                            <button v-if="permissions.submit && item.status === 'draft'" @click="submitRate(item.uuid)" class="rounded border border-amber-800 px-3 py-1.5 text-xs text-amber-300">Submit for review</button>
                            <button v-if="permissions.review && item.status === 'in_review'" @click="reviewRate(item.uuid, 'verify')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Verify source</button>
                            <button v-if="permissions.review && item.status === 'in_review'" @click="reviewRate(item.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject</button>
                        </div>
                    </article>
                    <p v-if="!rates.length" class="text-sm text-slate-500">No exchange-rate observations match these filters.</p>
                </div>
            </section>
        </div>
    </main>
</template>
