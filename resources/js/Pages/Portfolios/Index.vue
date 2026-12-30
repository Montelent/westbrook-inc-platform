<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Instrument = { uuid: string; symbol: string; name: string; quote_currency_code: string };
type Portfolio = {
    uuid: string; portfolio_code: string; name: string; mandate_type: string; status: string; review_note: string | null; submitted_at: string | null; reviewed_at: string | null; reviewer?: { name: string } | null;
    base_currency: { code: string; name: string };
    investor_profile: { investor_code: string; legal_name: string; user?: { name: string; email: string } };
    positions: Array<{ uuid: string; as_of_date: string; quantity: string; quality_status: string; review: { decision: string; note: string; reviewed_at: string } | null; instrument: Instrument }>;
    valuation_analytics?: { history: Array<{ uuid: string; valuation_date: string; total_market_value: string; base_currency_code: string }>; latest: { uuid: string; valuation_date: string; total_market_value: string; base_currency_code: string } | null; previous: { uuid: string; valuation_date: string; total_market_value: string; base_currency_code: string } | null; change_amount: string | null; change_percent: string | null };
    exposure_analytics?: { valuation_run_uuid: string; valuation_date: string; base_currency_code: string; total_market_value: string; holdings: Array<{ instrument_id: number; symbol: string; name: string; asset_class: string; source_currency_code: string; amount: string; weight_percent: string | null }>; asset_classes: Array<{ category: string; amount: string; weight_percent: string | null }>; source_currencies: Array<{ category: string; amount: string; weight_percent: string | null }>; instrument_hhi: string | null; max_single_instrument_weight: string | null } | null;
    risk_assessments?: Array<{ metric_key: string; label: string; status: string; reason: string; observed_value: string | null; threshold_value: string | null; unit: string; effective_from?: string; risk_limit_uuid?: string }>;
    valuations?: Array<{ uuid: string; valuation_date: string; status: string; base_currency_code: string; total_market_value: string | null; position_count: number; valued_position_count: number; exception_count: number; generated_at: string; review: { decision: string; note: string; reviewed_at: string } | null; lines?: Array<{ uuid: string; status: string; reason: string | null; market_value_amount: string | null; quote_currency_code: string | null; fx_rate: string | null; fx_effective_at: string | null; converted_market_value_amount: string | null; instrument: { symbol: string; name: string }; reference_rate?: { id: number; base_currency_code: string; quote_currency_code: string; rate: string; effective_at: string } | null }> }>;
};
const props = defineProps<{
    portfolios: { data: Portfolio[]; links: Array<{ url: string | null; label: string; active: boolean }> };
    investorProfiles: Array<{ uuid: string; investor_code: string; legal_name: string }>;
    instruments: Instrument[];
    currencies: Array<{ code: string; name: string }>;
    permissions: { manage: boolean; recordPositions: boolean; reviewPositions: boolean; approve: boolean; runValuation: boolean; readValuations: boolean; reviewValuations: boolean; readExposure: boolean; readRiskAssessments: boolean; createRiskObservation: boolean; readAll: boolean };
}>();
const portfolioForm = useForm({ investor_profile_uuid: '', name: '', mandate_type: 'discretionary', base_currency_code: 'USD' });
const positionForm = useForm({
    instrument_uuid: '', as_of_date: new Date().toISOString().slice(0, 10), quantity: '',
    book_cost_amount: '', book_cost_currency_code: '', source_type: 'manual', source_reference: '', payload_hash: '',
});
function createPortfolio() { portfolioForm.post('/portfolios'); }
function recordPosition(uuid: string) {
    positionForm.post('/portfolios/' + uuid + '/positions', { preserveScroll: true });
}
const governanceForm = useForm({ decision: 'approve', note: '' });
const today = new Date().toISOString().slice(0, 10);
const valuationForm = useForm({ valuation_date: today });
function runValuation(uuid: string) {
    valuationForm.post('/portfolios/' + uuid + '/valuations', { preserveScroll: true });
}
const valuationReviewForm = useForm({ decision: 'accept', note: '' });
const riskObservationForm = useForm({ metric_key: 'portfolio.max_single_instrument_weight', severity_label: 'medium', description: '' });
function createRiskObservation(portfolioUuid: string, metricKey: string) {
    riskObservationForm.metric_key = metricKey;
    riskObservationForm.post('/portfolios/' + portfolioUuid + '/risk-observations', { preserveScroll: true });
}
function reviewValuation(uuid: string, decision: 'accept' | 'quarantine') {
    valuationReviewForm.decision = decision;
    valuationReviewForm.post('/portfolio-valuation-runs/' + uuid + '/review', { preserveScroll: true });
}
function submitPortfolio(uuid: string) {
    governanceForm.post('/portfolios/' + uuid + '/submit', { preserveScroll: true });
}
function reviewPortfolio(uuid: string, decision: 'approve' | 'reject') {
    governanceForm.decision = decision;
    governanceForm.post('/portfolios/' + uuid + '/review', { preserveScroll: true });
}
const reviewForm = useForm({ decision: 'accept', note: '' });
function reviewPosition(uuid: string, decision: 'accept' | 'quarantine') {
    reviewForm.decision = decision;
    reviewForm.post('/portfolio-position-snapshots/' + uuid + '/review', { preserveScroll: true });
}
</script>

<template>
    <Head title="Investment portfolios" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a v-if="permissions.readAll" href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Investment portfolios</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Portfolio registry and dated position snapshots. Quantities and book-cost inputs are source records only; this screen does not calculate market value, NAV, performance, exposure or investment recommendations.</p>
            </header>

            <section v-if="permissions.manage" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Create portfolio draft</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="createPortfolio">
                    <select v-model="portfolioForm.investor_profile_uuid" required class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                        <option value="" disabled>Select approved investor</option>
                        <option v-for="profile in investorProfiles" :key="profile.uuid" :value="profile.uuid">{{ profile.investor_code }} · {{ profile.legal_name }}</option>
                    </select>
                    <input v-model="portfolioForm.name" required maxlength="180" placeholder="Portfolio name" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    <select v-model="portfolioForm.mandate_type" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                        <option value="discretionary">Discretionary</option><option value="advisory">Advisory</option><option value="model">Model</option><option value="fund">Fund</option>
                    </select>
                    <select v-model="portfolioForm.base_currency_code" required class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                        <option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option>
                    </select>
                    <button :disabled="portfolioForm.processing" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold disabled:opacity-50">Create draft</button>
                </form>
                <p v-if="portfolioForm.errors.investor_profile_uuid || portfolioForm.errors.base_currency_code" class="mt-2 text-sm text-rose-300">{{ portfolioForm.errors.investor_profile_uuid || portfolioForm.errors.base_currency_code }}</p>
            </section>

            <section class="space-y-4">
                <article v-for="portfolio in portfolios.data" :key="portfolio.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-mono text-xs text-indigo-300">{{ portfolio.portfolio_code }}</p>
                            <h2 class="mt-1 text-xl font-semibold">{{ portfolio.name }}</h2>
                            <p class="mt-1 text-sm text-slate-400">{{ portfolio.investor_profile.legal_name }} · {{ portfolio.investor_profile.investor_code }} · {{ portfolio.investor_profile.user?.email }}</p>
                        </div>
                        <div class="text-right text-sm"><span class="rounded-full bg-slate-800 px-3 py-1 text-xs">{{ portfolio.status }}</span><p class="mt-2 text-slate-400">{{ portfolio.mandate_type }} · {{ portfolio.base_currency.code }}</p><p v-if="portfolio.review_note" class="mt-1 max-w-xs text-xs text-slate-400">{{ portfolio.review_note }}</p><p v-if="portfolio.reviewer" class="mt-1 text-xs text-slate-500">Reviewed by {{ portfolio.reviewer.name }}</p></div>
                    </div>

                    <div v-if="permissions.manage && ['draft', 'rejected'].includes(portfolio.status)" class="mt-4"><button :disabled="governanceForm.processing" @click="submitPortfolio(portfolio.uuid)" class="rounded-lg border border-indigo-700 px-3 py-2 text-sm text-indigo-300 disabled:opacity-50">Submit for independent approval</button></div>
                    <div v-if="permissions.approve && portfolio.status === 'in_review'" class="mt-4 space-y-3"><textarea v-model="governanceForm.note" minlength="8" maxlength="1000" rows="2" placeholder="Independent approval rationale (minimum 8 characters)" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm"></textarea><div class="flex flex-wrap gap-2"><button :disabled="governanceForm.processing" @click="reviewPortfolio(portfolio.uuid, 'approve')" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold disabled:opacity-50">Approve and activate</button><button :disabled="governanceForm.processing" @click="reviewPortfolio(portfolio.uuid, 'reject')" class="rounded-lg bg-rose-800 px-3 py-2 text-sm font-semibold disabled:opacity-50">Reject portfolio</button></div></div>
                    <section v-if="permissions.readExposure" class="mt-5 rounded-lg border border-amber-900/60 bg-slate-950 p-4"><div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold">Portfolio concentration snapshot</h3><span v-if="portfolio.exposure_analytics" class="text-xs text-slate-500">As of {{ portfolio.exposure_analytics.valuation_date }}</span></div><p class="mt-1 text-xs text-slate-500">Calculated only from the latest complete valuation run with an accepted independent review. These are concentration indicators, not a full risk model.</p><div v-if="portfolio.exposure_analytics" class="mt-3 grid gap-3 sm:grid-cols-3"><div class="rounded bg-slate-900 p-3"><p class="text-xs text-slate-500">Recorded position value</p><p class="mt-1 font-mono text-sm">{{ portfolio.exposure_analytics.total_market_value }} {{ portfolio.exposure_analytics.base_currency_code }}</p></div><div class="rounded bg-slate-900 p-3"><p class="text-xs text-slate-500">Largest instrument weight</p><p class="mt-1 text-sm">{{ portfolio.exposure_analytics.max_single_instrument_weight ?? '—' }}%</p></div><div class="rounded bg-slate-900 p-3"><p class="text-xs text-slate-500">Instrument concentration HHI</p><p class="mt-1 text-sm">{{ portfolio.exposure_analytics.instrument_hhi ?? '—' }}</p></div></div><div v-if="portfolio.exposure_analytics" class="mt-4 grid gap-4 lg:grid-cols-2"><div><h4 class="mb-2 text-xs font-semibold">Largest holdings</h4><div v-for="holding in portfolio.exposure_analytics.holdings" :key="holding.instrument_id" class="flex justify-between gap-2 border-t border-slate-800 py-2 text-xs"><span>{{ holding.symbol }} · {{ holding.name }}</span><span class="text-right">{{ holding.weight_percent ?? '—' }}%</span></div></div><div class="grid gap-4 sm:grid-cols-2"><div><h4 class="mb-2 text-xs font-semibold">Asset-class mix</h4><div v-for="item in portfolio.exposure_analytics.asset_classes" :key="item.category" class="flex justify-between gap-2 border-t border-slate-800 py-2 text-xs"><span>{{ item.category }}</span><span>{{ item.weight_percent ?? '—' }}%</span></div></div><div><h4 class="mb-2 text-xs font-semibold">Source-currency mix</h4><div v-for="item in portfolio.exposure_analytics.source_currencies" :key="item.category" class="flex justify-between gap-2 border-t border-slate-800 py-2 text-xs"><span>{{ item.category }}</span><span>{{ item.weight_percent ?? '—' }}%</span></div></div></div></div><div v-if="portfolio.exposure_analytics && permissions.readRiskAssessments" class="mt-4 border-t border-slate-800 pt-3"><h4 class="mb-2 text-xs font-semibold">Approved concentration limit assessments</h4><div v-for="assessment in (portfolio.risk_assessments ?? [])" :key="assessment.metric_key" class="border-t border-slate-800 py-2"><div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-medium">{{ assessment.label }}</span><span class="rounded border border-slate-700 px-2 py-1 text-[10px] uppercase">{{ assessment.status.replaceAll('_', ' ') }}</span></div><p class="mt-1 text-xs text-slate-400">Observed {{ assessment.observed_value ?? '—' }} {{ assessment.unit }} · Approved maximum {{ assessment.threshold_value ?? '—' }} {{ assessment.unit }}</p><p class="mt-1 text-xs text-slate-500">{{ assessment.reason }}</p><div v-if="assessment.status === 'breach' && permissions.createRiskObservation" class="mt-2 grid gap-2 sm:grid-cols-[140px_1fr_auto]"><select v-model="riskObservationForm.severity_label" class="rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select><input v-model="riskObservationForm.description" minlength="8" maxlength="5000" placeholder="Describe the risk and required follow-up" class="rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs" /><button type="button" :disabled="riskObservationForm.processing" @click="createRiskObservation(portfolio.uuid, assessment.metric_key)" class="rounded bg-amber-700 px-2 py-1 text-xs disabled:opacity-50">Create risk observation</button></div></div><p class="mt-2 text-[10px] text-amber-300">A breach is a calculated policy comparison only. It does not automatically create an alert, risk observation or trading restriction.</p></div><p v-if="!portfolio.exposure_analytics" class="mt-3 text-xs text-slate-500">No accepted complete valuation run is available for concentration analysis.</p></section>
                    <section v-if="permissions.readValuations" class="mt-5 rounded-lg border border-slate-800 bg-slate-950 p-4"><div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold">Indicative valuation history</h3><div v-if="permissions.runValuation && portfolio.status === 'active'" class="flex flex-wrap items-center gap-2"><input v-model="valuationForm.valuation_date" type="date" :max="today" class="rounded border border-slate-700 bg-slate-950 px-2 py-2 text-xs" /><button :disabled="valuationForm.processing" @click="runValuation(portfolio.uuid)" class="rounded-lg border border-cyan-700 px-3 py-2 text-xs font-semibold text-cyan-300 disabled:opacity-50">Generate indicative valuation</button></div></div><p class="mt-1 text-xs text-slate-500">This is recorded-position market value only, not NAV or an official valuation. Runs with exceptions do not publish a total.</p><div v-for="valuation in (portfolio.valuations ?? [])" :key="valuation.uuid" class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-800 pt-3 text-sm"><div><span class="font-medium">{{ valuation.valuation_date }}</span><span class="ml-2 text-xs text-slate-400">{{ valuation.status }}</span><p class="mt-1 text-xs text-slate-500">{{ valuation.valued_position_count }}/{{ valuation.position_count }} positions valued · {{ valuation.exception_count }} exceptions</p></div><div class="text-right font-mono">{{ valuation.total_market_value ?? '—' }} {{ valuation.base_currency_code }}</div><div v-if="valuation.review" class="mt-1 text-right text-xs text-slate-400">{{ valuation.review.decision }} · {{ valuation.review.reviewed_at }}</div><div v-if="!valuation.review && permissions.reviewValuations && valuation.status === 'complete'" class="mt-2 flex flex-col gap-2"><input v-model="valuationReviewForm.note" minlength="8" maxlength="1000" placeholder="Independent review reason (8+ chars)" class="rounded border border-slate-700 bg-slate-900 px-2 py-1 text-xs" /><div class="flex justify-end gap-2"><button type="button" :disabled="valuationReviewForm.processing" @click="reviewValuation(valuation.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1 text-xs">Accept</button><button type="button" :disabled="valuationReviewForm.processing" @click="reviewValuation(valuation.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1 text-xs">Quarantine</button></div></div></div><details v-for="valuation in (portfolio.valuations ?? [])" :key="valuation.uuid + '-lines'" class="mt-2 border-t border-slate-800 pt-2 text-xs"><summary class="cursor-pointer text-cyan-300">View source lines and FX provenance</summary><div v-for="line in (valuation.lines ?? [])" :key="line.uuid" class="mt-2 rounded bg-slate-900 p-2"><p class="font-medium">{{ line.instrument.symbol }} · {{ line.status }}</p><p class="mt-1 text-slate-400">{{ line.market_value_amount ?? '—' }} {{ line.quote_currency_code ?? '' }} → {{ line.converted_market_value_amount ?? '—' }} {{ valuation.base_currency_code }}</p><p v-if="line.reference_rate" class="mt-1 text-slate-500">Verified FX source #{{ line.reference_rate.id }} · {{ line.reference_rate.base_currency_code }}/{{ line.reference_rate.quote_currency_code }} @ {{ line.reference_rate.rate }} · {{ line.reference_rate.effective_at }}</p><p v-if="line.reason" class="mt-1 text-amber-300">{{ line.reason }}</p></div></details><div v-if="portfolio.valuation_analytics?.latest" class="mt-4 border-t border-slate-800 pt-3"><h4 class="text-xs font-semibold text-slate-300">Accepted indicative value movement</h4><p class="mt-1 text-sm">{{ portfolio.valuation_analytics.latest.valuation_date }} · {{ portfolio.valuation_analytics.latest.total_market_value }} {{ portfolio.valuation_analytics.latest.base_currency_code }}</p><p v-if="portfolio.valuation_analytics.previous" class="mt-1 text-xs text-slate-400">Change since {{ portfolio.valuation_analytics.previous.valuation_date }}: {{ portfolio.valuation_analytics.change_amount }} {{ portfolio.valuation_analytics.latest.base_currency_code }}<span v-if="portfolio.valuation_analytics.change_percent !== null"> ({{ portfolio.valuation_analytics.change_percent }}%)</span><span v-else> (percentage unavailable from a zero starting value)</span></p><p v-else class="mt-1 text-xs text-slate-500">A second accepted valuation on a different date is needed to show value movement.</p><details class="mt-2 text-xs"><summary class="cursor-pointer text-cyan-300">Accepted valuation history (up to 12 dates)</summary><div v-for="run in portfolio.valuation_analytics.history" :key="run.uuid" class="mt-1 flex justify-between gap-2 border-t border-slate-800 py-1"><span>{{ run.valuation_date }}</span><span class="font-mono">{{ run.total_market_value }} {{ run.base_currency_code }}</span></div></details><p class="mt-2 text-xs text-amber-300">Value movement is not investment performance or an investor return; cash flows, fees, taxes and distributions are not adjusted.</p></div><p v-if="!(portfolio.valuations ?? []).length" class="mt-3 text-xs text-slate-500">No valuation runs have been generated.</p></section>
                    <div class="mt-5 overflow-x-auto">
                        <h3 class="mb-2 text-sm font-semibold">Latest position snapshots</h3>
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="text-xs text-slate-400"><tr><th class="p-2">Instrument</th><th class="p-2">As of</th><th class="p-2">Quantity</th><th class="p-2">Record state</th><th class="p-2">Independent review</th></tr></thead>
                            <tbody>
                                <tr v-for="position in portfolio.positions" :key="position.uuid" class="border-t border-slate-800">
                                    <td class="p-2">{{ position.instrument.symbol }} · {{ position.instrument.name }}</td><td class="p-2">{{ position.as_of_date }}</td><td class="p-2">{{ position.quantity }}</td><td class="p-2">{{ position.review?.decision ?? position.quality_status }}</td><td class="p-2"><div v-if="!position.review && permissions.reviewPositions" class="flex min-w-52 flex-col gap-2"><input v-model="reviewForm.note" maxlength="1000" placeholder="Review reason (8+ chars)" class="rounded border border-slate-700 bg-slate-950 px-2 py-1" /><div class="flex gap-2"><button type="button" @click="reviewPosition(position.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1 text-xs">Accept</button><button type="button" @click="reviewPosition(position.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1 text-xs">Quarantine</button></div></div><span v-else>{{ position.review?.decision ?? 'Pending' }}</span></td>
                                </tr>
                                <tr v-if="!portfolio.positions.length"><td colspan="5" class="p-3 text-slate-400">No position snapshots recorded.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <form v-if="permissions.recordPositions && portfolio.status === 'active'" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="recordPosition(portfolio.uuid)">
                        <select v-model="positionForm.instrument_uuid" required class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                            <option value="" disabled>Select instrument</option><option v-for="instrument in instruments" :key="instrument.uuid" :value="instrument.uuid">{{ instrument.symbol }} · {{ instrument.name }}</option>
                        </select>
                        <input v-model="positionForm.as_of_date" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="positionForm.quantity" type="number" min="0" step="0.0000000001" required placeholder="Quantity" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="positionForm.source_reference" required minlength="2" maxlength="160" placeholder="Source reference" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="positionForm.book_cost_amount" type="number" min="0" step="0.00000001" placeholder="Book cost (optional)" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <select v-model="positionForm.book_cost_currency_code" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option value="">Cost currency (optional)</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }}</option></select>
                        <select v-model="positionForm.source_type" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option value="manual">Manual</option><option value="provider">Provider</option><option value="custodian">Custodian</option></select>
                        <input v-model="positionForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 payload hash" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                        <button :disabled="positionForm.processing" class="rounded-lg border border-emerald-700 px-4 py-2 text-sm font-semibold text-emerald-300 disabled:opacity-50">Record snapshot</button>
                    </form>
                </article>
                <p v-if="!portfolios.data.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-400">No investment portfolios are available.</p>
            </section>
        </div>
    </main>
</template>
