<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';

type Portfolio = { uuid: string; portfolio_code: string; name: string; base_currency_code: string };
type Draft = {
    uuid: string;
    insight_type: string;
    generation_type: string;
    provider_code: string;
    model_name: string;
    prompt_version: string;
    content: string;
    source_snapshot: { current_valuation_date: string; currency_code: string; current_total_market_value: string; open_operations_exceptions: number; critical_operations_exceptions: number };
    source_hash: string;
    status: string;
    generated_by: number;
    generated_at: string;
    portfolio?: Portfolio;
    generator?: { name: string };
    review?: { decision: string; note: string; reviewer?: { name: string } } | null;
};
const props = defineProps<{ portfolios: Portfolio[]; drafts: Draft[]; providerCodes: string[]; externalAiEnabled: boolean; currentUserId: number }>();
function generate(portfolio: Portfolio) {
    router.post('/financial-intelligence/portfolios/' + portfolio.uuid + '/summary', {}, { preserveScroll: true });
}
function review(draft: Draft, decision: 'approve' | 'reject') {
    const note = window.prompt('Enter independent insight review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/financial-intelligence/' + draft.uuid + '/review', { decision, note }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Financial intelligence" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Financial intelligence</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Create source-backed portfolio summaries for internal review. Drafts cannot change financial records and are not visible to investors through this workspace.</p>
            </header>

            <section class="rounded-xl border border-amber-900/70 bg-amber-950/20 p-4 text-sm text-amber-200"><p class="font-semibold">AI provider status</p><p class="mt-1 text-xs leading-5">External AI generation is {{ externalAiEnabled ? 'enabled by configuration' : 'disabled' }}. Registered providers: {{ providerCodes.length ? providerCodes.join(', ') : 'none' }}. The available summary generator is deterministic and does not use an AI model. No external AI provider or credentials are configured by this feature.</p></section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Generate a portfolio summary draft</h2>
                <p class="mt-1 text-sm text-slate-400">Uses the latest accepted valuation and open operations-exception counts. It explicitly labels valuation movement as distinct from investment return.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><article v-for="portfolio in portfolios" :key="portfolio.uuid" class="rounded-lg border border-slate-800 p-4"><p class="font-mono text-xs text-cyan-300">{{ portfolio.portfolio_code }}</p><h3 class="mt-1 font-semibold">{{ portfolio.name }}</h3><p class="mt-1 text-xs text-slate-500">Base currency: {{ portfolio.base_currency_code }}</p><button @click="generate(portfolio)" class="mt-3 rounded bg-indigo-700 px-3 py-2 text-xs">Generate summary draft</button></article></div>
                <p v-if="!portfolios.length" class="mt-3 text-sm text-slate-500">No active portfolios.</p>
            </section>

            <section class="space-y-4">
                <h2 class="text-xl font-semibold">Insight drafts and reviews</h2>
                <article v-for="draft in drafts" :key="draft.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap justify-between gap-2"><div><p class="font-mono text-xs text-slate-500">{{ draft.portfolio?.portfolio_code }} · {{ draft.insight_type }} · {{ draft.generation_type }} · {{ draft.provider_code }}/{{ draft.model_name }}</p><h3 class="mt-1 text-lg font-semibold">{{ draft.portfolio?.name }}</h3></div><span class="rounded border border-slate-700 px-2 py-1 text-xs">{{ draft.status }}</span></div>
                    <p class="mt-4 whitespace-pre-line text-sm leading-6 text-slate-300">{{ draft.content }}</p>
                    <div class="mt-4 rounded border border-slate-800 p-3 text-xs text-slate-500"><p>Generated {{ draft.generated_at }} by {{ draft.generator?.name }} · Prompt {{ draft.prompt_version }}</p><p class="mt-1 break-all">Source SHA-256: {{ draft.source_hash }}</p><p class="mt-1">Valuation: {{ draft.source_snapshot.current_valuation_date }} · {{ draft.source_snapshot.currency_code }} {{ draft.source_snapshot.current_total_market_value }} · Open exceptions: {{ draft.source_snapshot.open_operations_exceptions }} · Critical: {{ draft.source_snapshot.critical_operations_exceptions }}</p></div>
                    <p v-if="draft.review?.note" class="mt-3 text-xs text-slate-400">Review: {{ draft.review.note }} · {{ draft.review.reviewer?.name }}</p>
                    <div v-if="draft.status === 'draft' && draft.generated_by !== props.currentUserId" class="mt-3 flex gap-2"><button @click="review(draft, 'approve')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Approve draft</button><button @click="review(draft, 'reject')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject draft</button></div>
                </article>
                <p v-if="!drafts.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-500">No financial insight drafts have been generated.</p>
            </section>
        </div>
    </main>
</template>
