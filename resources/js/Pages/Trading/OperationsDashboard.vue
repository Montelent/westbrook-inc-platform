<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

type ExceptionItem = { uuid: string; title: string; severity: string; status: string; created_at: string; order?: { order_reference: string } | null; portfolio?: { portfolio_code: string } | null; assignee?: { name: string } | null };
type SettlementItem = { uuid: string; settlement_reference: string; status: string; net_cash_amount: string; currency_code: string; review?: { decision: string } | null; fill?: { order?: { order_reference: string } | null } | null };
type StatementItem = { uuid: string; statement_reference: string; statement_line_reference: string; mismatch_reasons: string[]; review?: { decision: string } | null; fill?: { order?: { order_reference: string } | null } | null };
defineProps<{
    metrics: Record<string, number>;
    recentExceptions: ExceptionItem[];
    recentSettlements: SettlementItem[];
    recentStatementMismatches: StatementItem[];
}>();
const metricLabels: Record<string, string> = {
    orders_in_review: 'Orders awaiting review',
    approved_orders: 'Approved instructions',
    pending_fill_reviews: 'Fill reports awaiting review',
    quarantined_fills: 'Quarantined fills',
    failed_settlements: 'Failed settlements',
    pending_settlement_reviews: 'Settlement reviews pending',
    statement_mismatches: 'Statement mismatches',
    pending_statement_reviews: 'Statement reviews pending',
    pending_post_settlement_reconciliations: 'Post-settlement reviews pending',
    open_exceptions: 'Open operations exceptions',
    critical_exceptions: 'Critical exceptions',
};
</script>

<template>
    <Head title="Trading operations oversight" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Trading operations oversight</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Consolidated view of internal order review, external execution evidence, settlement reconciliation and unresolved operations exceptions.</p>
                <nav class="mt-4 flex flex-wrap gap-2 text-xs"><a href="/trading/orders" class="rounded border border-slate-700 px-3 py-2 text-cyan-300">Trade orders</a><a href="/trading/exceptions" class="rounded border border-slate-700 px-3 py-2 text-cyan-300">Exception register</a><a href="/trading/exports" class="rounded border border-slate-700 px-3 py-2 text-cyan-300">Audit exports</a></nav>
            </header>

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="(value, key) in metrics" :key="key" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">{{ metricLabels[key] || key }}</p><p class="mt-2 text-3xl font-semibold tabular-nums">{{ value }}</p></article>
            </section>

            <section class="grid gap-5 lg:grid-cols-2">
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><div class="flex items-center justify-between"><h2 class="font-semibold">Open operations exceptions</h2><a href="/trading/exceptions" class="text-xs text-cyan-300 underline">View register</a></div><div v-for="item in recentExceptions" :key="item.uuid" class="mt-3 border-t border-slate-800 pt-3"><p class="text-sm font-medium">{{ item.title }}</p><p class="mt-1 text-xs text-slate-500">{{ item.severity }} · {{ item.status }} · {{ item.order?.order_reference || 'No linked order' }} · {{ item.assignee?.name || 'Unassigned' }}</p></div><p v-if="!recentExceptions.length" class="mt-3 text-sm text-slate-500">No open exceptions.</p></article>
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5"><div class="flex items-center justify-between"><h2 class="font-semibold">Recent settlements</h2><a href="/trading/orders" class="text-xs text-cyan-300 underline">View orders</a></div><div v-for="item in recentSettlements" :key="item.uuid" class="mt-3 border-t border-slate-800 pt-3"><p class="text-sm font-medium">{{ item.settlement_reference }}</p><p class="mt-1 text-xs text-slate-500">{{ item.status }} · {{ item.net_cash_amount }} {{ item.currency_code }} · review {{ item.review?.decision || 'pending' }} · {{ item.fill?.order?.order_reference || 'No order' }}</p></div><p v-if="!recentSettlements.length" class="mt-3 text-sm text-slate-500">No settlement reports.</p></article>
                <article class="rounded-xl border border-slate-800 bg-slate-900 p-5 lg:col-span-2"><div class="flex items-center justify-between"><h2 class="font-semibold">Recent statement mismatches</h2><a href="/trading/exports" class="text-xs text-cyan-300 underline">Export audit records</a></div><div v-for="item in recentStatementMismatches" :key="item.uuid" class="mt-3 border-t border-slate-800 pt-3"><p class="text-sm font-medium">{{ item.statement_reference }} · {{ item.statement_line_reference }}</p><p class="mt-1 text-xs text-rose-300">{{ item.mismatch_reasons.join(', ') }}</p><p class="mt-1 text-xs text-slate-500">Review {{ item.review?.decision || 'pending' }} · {{ item.fill?.order?.order_reference || 'No order' }}</p></div><p v-if="!recentStatementMismatches.length" class="mt-3 text-sm text-slate-500">No statement mismatches.</p></article>
            </section>
        </div>
    </main>
</template>
