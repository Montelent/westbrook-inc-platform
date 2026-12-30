<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Instrument = { id: number; uuid: string; symbol: string; name: string; asset_class: string; quote_currency_code: string };
type Assignment = {
    uuid: string; effective_from: string; effective_to: string | null;
    mandate: { mandate_code: string; name: string; permitted_instruments: string[] };
    portfolio: { portfolio_code: string; name: string; base_currency_code: string };
};
type PreTradeAssessment = { uuid: string; decision: 'passed' | 'blocked'; reason_code: string; summary: string; currency_code: string; estimated_order_amount: string | null; verified_available_amount: string | null; verified_available_quantity: string | null; assessed_at: string };
type PreTradeRiskAssessment = { uuid: string; decision: 'passed' | 'blocked'; reason_code: string; summary: string; base_currency_code: string; projected_total_market_value: string | null; projected_max_single_instrument_weight: string | null; projected_instrument_hhi: string | null; risk_limit_results: Array<{ label: string; status: string; observed_value: string | null; threshold_value: string | null; unit: string }>; assessed_at: string };
type SettlementReport = { uuid: string; settlement_reference: string; status: string; settlement_date: string | null; cash_movement_direction: string; gross_amount: string; fee_amount: string; net_cash_amount: string; currency_code: string; reporter?: { name: string }; review?: { decision: string; note: string; reviewer?: { name: string } } | null };
type StatementMatch = { uuid: string; source_institution: string; statement_reference: string; statement_line_reference: string; match_status: string; mismatch_reasons: string[]; review?: { decision: string; note: string; reviewer?: { name: string } } | null };
type ExecutionFill = { uuid: string; venue: string; external_execution_reference: string; executed_quantity: string; execution_price: string; quote_currency_code: string; fee_amount: string | null; fee_currency_code: string | null; executed_at: string; settlement_date: string | null; source_type: string; source_reference: string; reporter?: { name: string }; review?: { decision: string; note: string; reviewer?: { name: string } } | null; settlement?: SettlementReport | null; statement_matches?: StatementMatch[] };
type Order = {
    uuid: string; order_reference: string; side: string; order_type: string; quantity: string;
    limit_price: string | null; currency_code: string; validity: string; status: string;
    review_note: string | null; review_checklist: Record<string, boolean> | null; cancellation_reason: string | null; created_at: string; pre_trade_assessments?: PreTradeAssessment[]; pre_trade_risk_assessments?: PreTradeRiskAssessment[]; execution_fills?: ExecutionFill[];
    trader_profile?: { trader_code: string; user?: { name: string } };
    portfolio?: { portfolio_code: string; name: string };
    mandate?: { mandate_code: string; name: string };
    instrument?: Instrument;
    creator?: { name: string };
    reviewer?: { name: string } | null;
};
const props = defineProps<{
    profile: { uuid: string; trader_code: string; status: string } | null;
    assignments: Assignment[];
    instruments: Instrument[];
    orders: Order[];
    managementOrders: Order[];
    permissions: { create: boolean; managementRead: boolean; approve: boolean; cancel: boolean; executionRead: boolean; executionRecord: boolean; executionReview: boolean; settlementRead: boolean; settlementRecord: boolean; settlementReview: boolean; statementRead: boolean; statementRecord: boolean; statementReview: boolean };
}>();

const orderForm = useForm({
    assignment_uuid: '', instrument_uuid: '', side: 'buy', order_type: 'market',
    quantity: '', limit_price: '', validity: 'day',
});
const fillForm = useForm({ venue: '', external_execution_reference: '', executed_quantity: '', execution_price: '', quote_currency_code: '', fee_amount: '', fee_currency_code: '', executed_at: new Date().toISOString().slice(0, 16), settlement_date: '', source_type: 'manual', source_reference: '', payload_hash: '' });
const settlementForm = useForm({ settlement_reference: '', status: 'settled', settlement_date: new Date().toISOString().slice(0, 10), gross_amount: '', fee_amount: '', net_cash_amount: '', currency_code: '', source_type: 'statement', source_reference: '', payload_hash: '' });
const activeStatementFillUuid = ref('');
const statementForm = useForm({ source_institution: '', masked_account_reference: '', statement_reference: '', statement_line_reference: '', venue: '', external_execution_reference: '', side: 'buy', instrument_symbol: '', executed_at: '', executed_quantity: '', execution_price: '', currency_code: '', gross_amount: '', fee_amount: '', net_cash_amount: '', settlement_status: 'settled', settlement_date: '', payload_hash: '' });
const reviewForm = useForm({ decision: 'approve', note: '', review_checklist: { mandate_scope: false, cash_or_holdings: false, risk_limits: false, market_conditions: false, compliance_screening: false, settlement_readiness: false } });
const reviewChecks = [
    { key: 'mandate_scope', label: 'Mandate and portfolio scope confirmed' },
    { key: 'cash_or_holdings', label: 'Cash availability / sell holdings checked' },
    { key: 'risk_limits', label: 'Applicable risk limits reviewed' },
    { key: 'market_conditions', label: 'Market conditions and price basis reviewed' },
    { key: 'compliance_screening', label: 'Compliance and sanctions checks completed' },
    { key: 'settlement_readiness', label: 'Settlement and custody readiness confirmed' },
] as const;
const selectedAssignment = computed(() => props.assignments.find((item) => item.uuid === orderForm.assignment_uuid) || null);
const aliases: Record<string, string[]> = {
    equity: ['equities'], fund: ['funds'], bond: ['bonds', 'fixed_income', 'fixed income'],
    index: ['indices', 'indexes'], fx_pair: ['fx', 'fx_pairs', 'currency_pairs'],
    commodity: ['commodities'], crypto: ['cryptocurrencies', 'digital_assets'],
};
const permittedInstruments = computed(() => {
    if (!selectedAssignment.value) return [];
    const allowed = selectedAssignment.value.mandate.permitted_instruments.map((item) => item.trim().toLowerCase());
    return props.instruments.filter((instrument) => {
        const assetClass = instrument.asset_class.toLowerCase();
        return allowed.includes(assetClass)
            || allowed.includes(instrument.symbol.toLowerCase())
            || (aliases[assetClass] || []).some((alias) => allowed.includes(alias));
    });
});
watch(() => orderForm.assignment_uuid, () => { orderForm.instrument_uuid = ''; });
function createOrder() {
    orderForm.post('/trading/orders', { preserveScroll: true, onSuccess: () => orderForm.reset() });
}
function submitOrder(uuid: string) { router.post('/trading/orders/' + uuid + '/submit', {}, { preserveScroll: true }); }
function reviewOrder(uuid: string, decision: 'approve' | 'reject') {
    reviewForm.decision = decision;
    if (reviewForm.note.trim().length < 8) {
        window.alert('Enter an independent review note of at least 8 characters.');
        return;
    }
    if (decision === 'approve' && Object.values(reviewForm.review_checklist).some((checked) => checked !== true)) {
        window.alert('Confirm every checklist item before approving this instruction.');
        return;
    }
    reviewForm.post('/trading/management/orders/' + uuid + '/review', { preserveScroll: true, onSuccess: () => reviewForm.reset() });
}
function recordExecutionFill(order: Order) {
    fillForm.quote_currency_code = order.currency_code;
    fillForm.post('/trading/orders/' + order.uuid + '/execution-fills', { preserveScroll: true, onSuccess: () => fillForm.reset() });
}
function recordSettlement(fill: ExecutionFill) {
    settlementForm.currency_code = fill.quote_currency_code;
    settlementForm.gross_amount = '';
    settlementForm.fee_amount = fill.fee_amount || '0';
    settlementForm.post('/trading/execution-fills/' + fill.uuid + '/settlement-reports', { preserveScroll: true, onSuccess: () => settlementForm.reset() });
}
function openStatementMatch(fill: ExecutionFill, order: Order) {
    const settlement = fill.settlement;
    if (!settlement) return;
    activeStatementFillUuid.value = fill.uuid;
    statementForm.source_institution = '';
    statementForm.masked_account_reference = '';
    statementForm.statement_reference = '';
    statementForm.statement_line_reference = '';
    statementForm.venue = fill.venue;
    statementForm.external_execution_reference = fill.external_execution_reference;
    statementForm.side = order.side;
    statementForm.instrument_symbol = order.instrument?.symbol || '';
    statementForm.executed_at = fill.executed_at;
    statementForm.executed_quantity = fill.executed_quantity;
    statementForm.execution_price = fill.execution_price;
    statementForm.currency_code = fill.quote_currency_code;
    statementForm.gross_amount = settlement.gross_amount;
    statementForm.fee_amount = settlement.fee_amount;
    statementForm.net_cash_amount = settlement.net_cash_amount;
    statementForm.settlement_status = settlement.status;
    statementForm.settlement_date = settlement.settlement_date || '';
    statementForm.payload_hash = '';
}
function recordStatementMatch(fill: ExecutionFill) {
    statementForm.post('/trading/execution-fills/' + fill.uuid + '/statement-matches', { preserveScroll: true, onSuccess: () => { statementForm.reset(); activeStatementFillUuid.value = ''; } });
}
function reviewStatementMatch(uuid: string, decision: 'accept' | 'quarantine') {
    const note = window.prompt('Enter independent official statement matching review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/statement-matches/' + uuid + '/review', { decision, note }, { preserveScroll: true });
}
function reviewSettlement(uuid: string, decision: 'accept' | 'quarantine') {
    const note = window.prompt('Enter independent settlement review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/settlement-reports/' + uuid + '/review', { decision, note }, { preserveScroll: true });
}
function reviewExecutionFill(uuid: string, decision: 'accept' | 'quarantine') {
    const note = window.prompt('Enter independent execution-fill review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/execution-fills/' + uuid + '/review', { decision, note }, { preserveScroll: true });
}
function cancelOrder(uuid: string) {
    const reason = window.prompt('Enter the cancellation reason (minimum 8 characters):');
    if (!reason || reason.trim().length < 8) return;
    router.post('/trading/orders/' + uuid + '/cancel', { reason }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Trade order instructions" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <div class="flex flex-wrap gap-3 text-sm"><a href="/trading" class="text-emerald-300">← Trader portal</a><a href="/notifications" class="text-slate-400">Notifications</a></div>
                <p class="mt-4 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Trading controls</p>
                <h1 class="mt-2 text-3xl font-semibold">Trade order instructions</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Create, submit and review internal trade instructions against portfolio-bound mandates. Approval does not transmit an order to a broker or exchange.</p>
                <p class="mt-2 text-xs text-amber-300">No execution, routing, settlement, custody movement or investor-capital allocation is connected.</p>
            </header>

            <section v-if="permissions.create && profile?.status === 'approved'" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Create order instruction</h2>
                <p class="mt-1 text-xs text-slate-400">Only active portfolio-bound assignments and mandate-permitted instruments are selectable.</p>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="createOrder">
                    <label class="text-xs text-slate-400">Mandate / portfolio<select v-model="orderForm.assignment_uuid" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select assignment</option><option v-for="assignment in assignments" :key="assignment.uuid" :value="assignment.uuid">{{ assignment.mandate.mandate_code }} · {{ assignment.portfolio.portfolio_code }}</option></select></label>
                    <label class="text-xs text-slate-400">Instrument<select v-model="orderForm.instrument_uuid" required :disabled="!selectedAssignment" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select permitted instrument</option><option v-for="instrument in permittedInstruments" :key="instrument.uuid" :value="instrument.uuid">{{ instrument.symbol }} · {{ instrument.name }} ({{ instrument.quote_currency_code }})</option></select></label>
                    <label class="text-xs text-slate-400">Side<select v-model="orderForm.side" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="buy">Buy</option><option value="sell">Sell</option></select></label>
                    <label class="text-xs text-slate-400">Order type<select v-model="orderForm.order_type" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="market">Market instruction</option><option value="limit">Limit instruction</option></select></label>
                    <label class="text-xs text-slate-400">Quantity<input v-model="orderForm.quantity" type="number" min="0.0000000001" step="0.0000000001" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label v-if="orderForm.order_type === 'limit'" class="text-xs text-slate-400">Limit price<input v-model="orderForm.limit_price" type="number" min="0.000000000001" step="0.000000000001" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Validity<select v-model="orderForm.validity" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="day">Day</option><option value="gtc">Good till cancelled</option></select></label>
                    <div class="sm:col-span-2 lg:col-span-3 flex justify-end"><button :disabled="orderForm.processing || !assignments.length || !permittedInstruments.length" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold disabled:opacity-50">Save draft instruction</button></div>
                </form>
            </section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">My order instructions</h2>
                <div class="mt-4 space-y-3">
                    <article v-for="order in orders" :key="order.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-mono text-xs text-indigo-300">{{ order.order_reference }}</p><p class="mt-1 font-semibold">{{ order.side.toUpperCase() }} {{ order.quantity }} {{ order.instrument?.symbol }}</p><p class="mt-1 text-xs text-slate-400">{{ order.portfolio?.portfolio_code }} · {{ order.mandate?.mandate_code }} · {{ order.order_type }} {{ order.limit_price ? '@ ' + order.limit_price : '' }} {{ order.currency_code }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ order.status.replace('_', ' ') }}</span></div>
                        <p v-if="order.review_note" class="mt-2 text-xs text-slate-400">Review: {{ order.review_note }}</p><p v-if="order.review_checklist" class="mt-1 text-xs text-emerald-300">Approval checklist: {{ Object.values(order.review_checklist).filter(Boolean).length }}/6 confirmed</p><div v-if="order.pre_trade_assessments?.[0]" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p :class="order.pre_trade_assessments[0].decision === 'passed' ? 'text-emerald-300' : 'text-rose-300'">Latest pre-trade check: {{ order.pre_trade_assessments[0].decision }} · {{ order.pre_trade_assessments[0].reason_code }}</p><p class="mt-1 text-slate-400">{{ order.pre_trade_assessments[0].summary }}</p></div><div v-if="order.pre_trade_risk_assessments?.[0]" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p :class="order.pre_trade_risk_assessments[0].decision === 'passed' ? 'text-emerald-300' : 'text-rose-300'">Latest concentration check: {{ order.pre_trade_risk_assessments[0].decision }} · {{ order.pre_trade_risk_assessments[0].reason_code }}</p><p class="mt-1 text-slate-400">{{ order.pre_trade_risk_assessments[0].summary }}</p><p v-if="order.pre_trade_risk_assessments[0].projected_total_market_value" class="mt-1 text-slate-500">Projected portfolio value: {{ order.pre_trade_risk_assessments[0].projected_total_market_value }} {{ order.pre_trade_risk_assessments[0].base_currency_code }} · Max instrument weight: {{ order.pre_trade_risk_assessments[0].projected_max_single_instrument_weight }}% · HHI: {{ order.pre_trade_risk_assessments[0].projected_instrument_hhi }}</p><p v-for="metric in order.pre_trade_risk_assessments[0].risk_limit_results" :key="metric.label" class="mt-1 text-slate-400">{{ metric.label }}: {{ metric.status }} <span v-if="metric.observed_value !== null">({{ metric.observed_value }} / {{ metric.threshold_value }} {{ metric.unit }})</span></p></div>
                        <p v-if="order.cancellation_reason" class="mt-2 text-xs text-rose-300">Cancellation: {{ order.cancellation_reason }}</p><section v-if="permissions.executionRead" class="mt-3 border-t border-slate-800 pt-3"><h3 class="text-xs font-semibold text-slate-300">Externally reported execution fills</h3><div v-for="fill in order.execution_fills" :key="fill.uuid" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p class="font-mono text-indigo-300">{{ fill.venue }} · {{ fill.external_execution_reference }}</p><p class="mt-1 text-slate-300">{{ fill.executed_quantity }} × {{ fill.execution_price }} {{ fill.quote_currency_code }} · {{ fill.executed_at }}</p><p class="mt-1 text-slate-500">Reported by {{ fill.reporter?.name }} · {{ fill.review?.decision || 'awaiting independent review' }}</p><p v-if="fill.review?.note" class="mt-1 text-slate-400">{{ fill.review.note }}</p><div v-if="permissions.settlementRead && fill.settlement" class="mt-2 rounded border border-slate-800 p-2"><p class="text-slate-300">Settlement {{ fill.settlement.settlement_reference }} · {{ fill.settlement.status }} · {{ fill.settlement.cash_movement_direction }}</p><p class="mt-1 text-slate-400">{{ fill.settlement.net_cash_amount }} {{ fill.settlement.currency_code }} · {{ fill.settlement.settlement_date || 'No settlement date' }}</p><p class="mt-1 text-slate-500">Reported by {{ fill.settlement.reporter?.name }} · {{ fill.settlement.review?.decision || 'awaiting independent review' }}</p><p v-if="fill.settlement.review?.note" class="mt-1 text-slate-400">{{ fill.settlement.review.note }}</p><div v-if="permissions.settlementReview && !fill.settlement.review" class="mt-2 flex gap-2"><button @click="reviewSettlement(fill.settlement.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1">Accept settlement</button><button @click="reviewSettlement(fill.settlement.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1">Quarantine settlement</button></div></div><div v-if="permissions.statementRead" class="mt-2 rounded border border-slate-800 p-2"><p class="text-slate-300">Official statement matches</p><div v-for="match in fill.statement_matches" :key="match.uuid" class="mt-2 border-t border-slate-800 pt-2"><p :class="match.match_status === 'matched' ? 'text-emerald-300' : 'text-rose-300'">{{ match.source_institution }} · {{ match.statement_reference }} / {{ match.statement_line_reference }} · {{ match.match_status }} · {{ match.review?.decision || 'awaiting review' }}</p><p v-if="match.mismatch_reasons.length" class="mt-1 text-rose-300">Differences: {{ match.mismatch_reasons.join(', ') }}</p><p v-if="match.review?.note" class="mt-1 text-slate-400">{{ match.review.note }}</p><div v-if="permissions.statementReview && !match.review" class="mt-2 flex gap-2"><button @click="reviewStatementMatch(match.uuid, 'accept')" :disabled="match.match_status !== 'matched'" class="rounded bg-emerald-700 px-2 py-1 disabled:opacity-40">Accept match</button><button @click="reviewStatementMatch(match.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1">Quarantine</button></div></div><p v-if="!fill.statement_matches?.length" class="mt-1 text-xs text-slate-500">No official statement line matched yet.</p><button v-if="permissions.statementRecord && fill.settlement?.review?.decision === 'accepted' && !fill.statement_matches?.some((match) => match.review?.decision === 'accepted') && activeStatementFillUuid !== fill.uuid" @click="openStatementMatch(fill, order)" class="mt-3 rounded border border-cyan-700 px-3 py-2 text-xs text-cyan-300">Enter official statement line</button><form v-if="activeStatementFillUuid === fill.uuid" class="mt-3 grid gap-2 sm:grid-cols-2" @submit.prevent="recordStatementMatch(fill)"><input v-model="statementForm.source_institution" required maxlength="180" placeholder="Broker / custodian institution" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.masked_account_reference" required maxlength="64" pattern="[*Xx0-9A-Za-z-]+" placeholder="Masked account reference only" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.statement_reference" required maxlength="180" placeholder="Statement reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.statement_line_reference" required maxlength="180" placeholder="Statement line reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.venue" required maxlength="120" placeholder="Statement venue" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.external_execution_reference" required maxlength="180" placeholder="Statement execution reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><select v-model="statementForm.side" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="buy">Buy</option><option value="sell">Sell</option></select><input v-model="statementForm.instrument_symbol" required maxlength="48" placeholder="Statement instrument symbol" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.executed_at" type="datetime-local" required class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.executed_quantity" type="number" min="0.0000000001" step="0.0000000001" required placeholder="Statement quantity" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.execution_price" type="number" min="0.000000000001" step="0.000000000001" required placeholder="Statement execution price" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.currency_code" required maxlength="3" placeholder="Currency" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs uppercase" /><input v-model="statementForm.gross_amount" type="number" min="0.000000000001" step="0.000000000001" required placeholder="Statement gross amount" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.fee_amount" type="number" min="0" step="0.000000000001" placeholder="Statement fee amount" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.net_cash_amount" type="number" min="0" step="0.000000000001" required placeholder="Statement net cash amount" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><select v-model="statementForm.settlement_status" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="settled">Settled</option><option value="failed">Failed</option></select><input v-model="statementForm.settlement_date" type="date" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="statementForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 statement source hash" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs sm:col-span-2" /><button :disabled="statementForm.processing" class="rounded border border-cyan-700 px-3 py-2 text-xs text-cyan-300 sm:col-span-2">Compare official statement line</button></form></div><form v-if="permissions.settlementRecord && fill.review?.decision === 'accepted' && !fill.settlement" class="mt-2 grid gap-2 sm:grid-cols-2" @submit.prevent="recordSettlement(fill)"><input v-model="settlementForm.settlement_reference" required maxlength="180" placeholder="External settlement reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><select v-model="settlementForm.status" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="settled">Settled</option><option value="failed">Failed</option></select><input v-model="settlementForm.settlement_date" type="date" :required="settlementForm.status === 'settled'" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="settlementForm.gross_amount" type="number" min="0" step="0.000000000001" required placeholder="Gross settlement amount" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="settlementForm.fee_amount" type="number" min="0" step="0.000000000001" placeholder="Same-currency fee amount" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="settlementForm.net_cash_amount" type="number" min="0" step="0.000000000001" required placeholder="Net cash movement (0 if failed)" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><select v-model="settlementForm.source_type" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="statement">Statement-derived</option><option value="manual">Manual report</option></select><input v-model="settlementForm.source_reference" required maxlength="180" placeholder="Statement / evidence reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="settlementForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 source hash" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs sm:col-span-2" /><button :disabled="settlementForm.processing" class="rounded border border-cyan-700 px-3 py-2 text-xs text-cyan-300 sm:col-span-2">Record settlement for review</button></form><div v-if="permissions.executionReview && !fill.review" class="mt-2 flex gap-2"><button @click="reviewExecutionFill(fill.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1">Accept report</button><button @click="reviewExecutionFill(fill.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1">Quarantine</button></div></div><p v-if="!order.execution_fills?.length" class="mt-1 text-xs text-slate-500">No external fill reports.</p><form v-if="permissions.executionRecord && order.status === 'approved'" class="mt-3 grid gap-2 sm:grid-cols-2" @submit.prevent="recordExecutionFill(order)"><input v-model="fillForm.venue" required maxlength="120" placeholder="Execution venue" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.external_execution_reference" required maxlength="180" placeholder="External execution reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.executed_quantity" type="number" min="0.0000000001" step="0.0000000001" required placeholder="Executed quantity" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.execution_price" type="number" min="0.000000000001" step="0.000000000001" required placeholder="Execution price" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.executed_at" type="datetime-local" required class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.settlement_date" type="date" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.fee_amount" type="number" min="0" step="0.0000000001" placeholder="Fee amount (optional)" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.fee_currency_code" maxlength="3" placeholder="Fee currency (if fee entered)" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs uppercase" /><select v-model="fillForm.source_type" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="manual">Manual report</option><option value="statement">Statement-derived</option></select><input v-model="fillForm.source_reference" required maxlength="180" placeholder="Statement / evidence reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 source hash" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs sm:col-span-2" /><button :disabled="fillForm.processing" class="rounded border border-indigo-700 px-3 py-2 text-xs text-indigo-300 sm:col-span-2">Record external fill for review</button></form></section>
                        <div class="mt-3 flex flex-wrap gap-2"><button v-if="order.status === 'draft'" @click="submitOrder(order.uuid)" class="rounded border border-amber-700 px-3 py-1.5 text-xs text-amber-300">Submit for review</button><button v-if="['draft','in_review','approved'].includes(order.status) && permissions.cancel" @click="cancelOrder(order.uuid)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Cancel instruction</button></div>
                    </article>
                    <p v-if="!orders.length" class="text-sm text-slate-500">No order instructions have been created.</p>
                </div>
            </section>

            <section v-if="permissions.managementRead" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Management order review register</h2>
                <div class="mt-4 space-y-3">
                    <article v-for="order in managementOrders" :key="order.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-mono text-xs text-indigo-300">{{ order.order_reference }}</p><p class="mt-1 font-semibold">{{ order.trader_profile?.trader_code }} · {{ order.trader_profile?.user?.name }} · {{ order.side.toUpperCase() }} {{ order.quantity }} {{ order.instrument?.symbol }}</p><p class="mt-1 text-xs text-slate-400">{{ order.portfolio?.portfolio_code }} · {{ order.mandate?.mandate_code }} · {{ order.order_type }} {{ order.limit_price ? '@ ' + order.limit_price : '' }} {{ order.currency_code }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ order.status.replace('_', ' ') }}</span></div>
                        <p v-if="order.review_note" class="mt-2 text-xs text-slate-400">Review: {{ order.review_note }}</p><div v-if="order.pre_trade_assessments?.[0]" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p :class="order.pre_trade_assessments[0].decision === 'passed' ? 'text-emerald-300' : 'text-rose-300'">Latest pre-trade check: {{ order.pre_trade_assessments[0].decision }} · {{ order.pre_trade_assessments[0].reason_code }}</p><p class="mt-1 text-slate-400">{{ order.pre_trade_assessments[0].summary }}</p><p class="mt-1 text-slate-500" v-if="order.pre_trade_assessments[0].estimated_order_amount">Estimate: {{ order.pre_trade_assessments[0].estimated_order_amount }} {{ order.pre_trade_assessments[0].currency_code }} · Available: {{ order.pre_trade_assessments[0].verified_available_amount }}</p></div>
                        <div v-if="order.pre_trade_risk_assessments?.[0]" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p :class="order.pre_trade_risk_assessments[0].decision === 'passed' ? 'text-emerald-300' : 'text-rose-300'">Latest concentration check: {{ order.pre_trade_risk_assessments[0].decision }} · {{ order.pre_trade_risk_assessments[0].reason_code }}</p><p class="mt-1 text-slate-400">{{ order.pre_trade_risk_assessments[0].summary }}</p><p v-if="order.pre_trade_risk_assessments[0].projected_total_market_value" class="mt-1 text-slate-500">Projected value: {{ order.pre_trade_risk_assessments[0].projected_total_market_value }} {{ order.pre_trade_risk_assessments[0].base_currency_code }} · Max weight: {{ order.pre_trade_risk_assessments[0].projected_max_single_instrument_weight }}% · HHI: {{ order.pre_trade_risk_assessments[0].projected_instrument_hhi }}</p><p v-for="metric in order.pre_trade_risk_assessments[0].risk_limit_results" :key="metric.label" class="mt-1 text-slate-400">{{ metric.label }}: {{ metric.status }} <span v-if="metric.observed_value !== null">({{ metric.observed_value }} / {{ metric.threshold_value }} {{ metric.unit }})</span></p></div>
                        <section v-if="permissions.executionRead" class="mt-3 border-t border-slate-800 pt-3"><h3 class="text-xs font-semibold text-slate-300">Externally reported execution fills</h3><div v-for="fill in order.execution_fills" :key="fill.uuid" class="mt-2 rounded border border-slate-800 p-2 text-xs"><p class="font-mono text-indigo-300">{{ fill.venue }} · {{ fill.external_execution_reference }}</p><p class="mt-1 text-slate-300">{{ fill.executed_quantity }} × {{ fill.execution_price }} {{ fill.quote_currency_code }} · {{ fill.executed_at }}</p><p class="mt-1 text-slate-500">Reported by {{ fill.reporter?.name }} · {{ fill.review?.decision || 'awaiting independent review' }}</p><p v-if="fill.review?.note" class="mt-1 text-slate-400">{{ fill.review.note }}</p><div v-if="permissions.executionReview && !fill.review" class="mt-2 flex gap-2"><button @click="reviewExecutionFill(fill.uuid, 'accept')" class="rounded bg-emerald-700 px-2 py-1">Accept report</button><button @click="reviewExecutionFill(fill.uuid, 'quarantine')" class="rounded bg-rose-800 px-2 py-1">Quarantine</button></div></div><p v-if="!order.execution_fills?.length" class="mt-1 text-xs text-slate-500">No external fill reports.</p><form v-if="permissions.executionRecord && order.status === 'approved'" class="mt-3 grid gap-2 sm:grid-cols-2" @submit.prevent="recordExecutionFill(order)"><input v-model="fillForm.venue" required maxlength="120" placeholder="Execution venue" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.external_execution_reference" required maxlength="180" placeholder="External execution reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.executed_quantity" type="number" min="0.0000000001" step="0.0000000001" required placeholder="Executed quantity" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.execution_price" type="number" min="0.000000000001" step="0.000000000001" required placeholder="Execution price" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.executed_at" type="datetime-local" required class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.settlement_date" type="date" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.fee_amount" type="number" min="0" step="0.0000000001" placeholder="Fee amount (optional)" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.fee_currency_code" maxlength="3" placeholder="Fee currency (if fee entered)" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs uppercase" /><select v-model="fillForm.source_type" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="manual">Manual report</option><option value="statement">Statement-derived</option></select><input v-model="fillForm.source_reference" required maxlength="180" placeholder="Statement / evidence reference" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs" /><input v-model="fillForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 source hash" class="rounded border border-slate-700 bg-slate-900 p-2 text-xs sm:col-span-2" /><button :disabled="fillForm.processing" class="rounded border border-indigo-700 px-3 py-2 text-xs text-indigo-300 sm:col-span-2">Record external fill for review</button></form></section><div v-if="permissions.approve && order.status === 'in_review'" class="mt-3 space-y-3 border-t border-slate-800 pt-3"><p class="text-xs font-semibold text-slate-300">Independent approval checklist</p><div class="grid gap-2 sm:grid-cols-2"><label v-for="check in reviewChecks" :key="check.key" class="flex items-start gap-2 text-xs text-slate-400"><input v-model="reviewForm.review_checklist[check.key]" type="checkbox" class="mt-0.5" />{{ check.label }}</label></div><textarea v-model="reviewForm.note" rows="2" maxlength="1000" placeholder="Independent review rationale (8+ characters)" class="w-full rounded border border-slate-700 bg-slate-950 p-2 text-xs"></textarea><div class="flex flex-wrap gap-2"><button @click="reviewOrder(order.uuid, 'approve')" class="rounded bg-emerald-700 px-3 py-1.5 text-xs">Approve instruction</button><button @click="reviewOrder(order.uuid, 'reject')" class="rounded bg-rose-800 px-3 py-1.5 text-xs">Reject instruction</button></div></div>
                        <button v-if="permissions.approve && ['draft','in_review','approved'].includes(order.status)" @click="cancelOrder(order.uuid)" class="mt-2 rounded border border-slate-700 px-3 py-1.5 text-xs">Cancel instruction</button>
                    </article>
                    <p v-if="!managementOrders.length" class="text-sm text-slate-500">No trade order instructions are recorded.</p>
                </div>
            </section>
        </div>
    </main>
</template>
