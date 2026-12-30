<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Clearance = { uuid: string; assessed_by: number; screening_type: string; decision: string; source_type: string; source_reference: string; findings_summary: string; valid_until: string | null; assessor?: { name: string }; review?: { decision: string; note: string; reviewer?: { name: string } } | null };
type Order = { uuid: string; created_by: number; order_reference: string; status: string; creator?: { name: string }; portfolio?: { portfolio_code: string; name: string }; instrument?: { symbol: string; name: string }; compliance_clearances: Clearance[] };
const props = defineProps<{ orders: Order[]; currentUserId: number }>();
const activeOrderUuid = ref('');
const form = useForm({ screening_type: 'sanctions', decision: 'clear', source_type: 'manual', source_reference: '', findings_summary: '', payload_hash: '', valid_until: new Date(Date.now() + 86400000).toISOString() });
function openForm(order: Order) {
    activeOrderUuid.value = order.uuid;
    form.reset();
    form.valid_until = new Date(Date.now() + 86400000).toISOString();
}
function record(order: Order) {
    form.post('/trading/orders/' + order.uuid + '/compliance-clearances', { preserveScroll: true, onSuccess: () => { form.reset(); activeOrderUuid.value = ''; } });
}
function review(clearance: Clearance, decision: 'accept' | 'quarantine') {
    const note = window.prompt('Enter independent compliance review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/compliance-clearances/' + clearance.uuid + '/review', { decision, note }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Trade order compliance clearance" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Trade order compliance clearance</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Record and independently review manual screening evidence before trade instructions can be submitted or approved. No external sanctions or restricted-party screening provider is connected.</p>
            </header>
            <section class="rounded-xl border border-amber-900 bg-slate-900 p-4 text-sm text-amber-300">Every order requires four current, independently accepted clearances: sanctions, restricted instruments, insider restrictions and market-abuse/dealing restrictions. A hold, escalation, missing review or expired clearance blocks submission and approval.</section>
            <section class="space-y-4">
                <article v-for="order in orders" :key="order.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-mono text-xs text-slate-500">{{ order.order_reference }} · {{ order.status }}</p><h2 class="mt-1 text-lg font-semibold">{{ order.instrument?.symbol }} · {{ order.instrument?.name }}</h2><p class="mt-1 text-xs text-slate-400">{{ order.portfolio?.portfolio_code }} · Maker: {{ order.creator?.name }}</p></div><button v-if="order.created_by !== props.currentUserId" @click="openForm(order)" class="rounded border border-cyan-700 px-3 py-2 text-xs text-cyan-300">Record screening</button></div>
                    <div class="mt-4 space-y-2"><div v-for="clearance in order.compliance_clearances" :key="clearance.uuid" class="rounded border border-slate-800 p-3"><div class="flex flex-wrap justify-between gap-2"><p class="text-sm font-medium">{{ clearance.screening_type }} · {{ clearance.decision }}</p><span class="text-xs text-slate-500">{{ clearance.review?.decision || 'awaiting review' }}</span></div><p class="mt-1 text-xs text-slate-400">{{ clearance.findings_summary }}</p><p class="mt-1 text-xs text-slate-500">Source {{ clearance.source_reference }} · Assessed by {{ clearance.assessor?.name }} · Valid until {{ clearance.valid_until || 'Not applicable' }}</p><p v-if="clearance.review?.note" class="mt-1 text-xs text-slate-400">{{ clearance.review.note }} · {{ clearance.review.reviewer?.name }}</p><div v-if="!clearance.review && clearance.assessed_by !== props.currentUserId && order.created_by !== props.currentUserId" class="mt-2 flex gap-2"><button @click="review(clearance, 'accept')" class="rounded bg-emerald-700 px-2 py-1 text-xs">Accept evidence</button><button @click="review(clearance, 'quarantine')" class="rounded bg-rose-800 px-2 py-1 text-xs">Quarantine</button></div></div><p v-if="!order.compliance_clearances.length" class="text-xs text-slate-500">No screening evidence recorded.</p></div>
                    <form v-if="activeOrderUuid === order.uuid" class="mt-4 grid gap-3 rounded border border-slate-700 p-3 sm:grid-cols-2" @submit.prevent="record(order)"><select v-model="form.screening_type" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="sanctions">Sanctions / restricted parties</option><option value="restricted_instrument">Restricted instrument</option><option value="insider_restriction">Insider restriction</option><option value="market_abuse">Market abuse / dealing restriction</option></select><select v-model="form.decision" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="clear">Clear</option><option value="hold">Hold</option><option value="escalate">Escalate</option></select><select v-model="form.source_type" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="manual">Manual review</option><option value="approved_list">Approved list reference</option><option value="provider_report">External provider report</option></select><input v-model="form.source_reference" required maxlength="180" placeholder="Screening source / evidence reference" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs" /><textarea v-model="form.findings_summary" required minlength="8" maxlength="1000" placeholder="Screening findings and rationale" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs sm:col-span-2"></textarea><input v-model="form.valid_until" type="text" placeholder="Validity expiry (ISO-8601, required for clear)" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs" /><input v-model="form.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 evidence hash" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs" /><button :disabled="form.processing" class="rounded bg-indigo-700 px-3 py-2 text-xs sm:col-span-2">Submit clearance for independent review</button></form>
                </article>
                <p v-if="!orders.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-400">No draft or submitted trade instructions require compliance clearance.</p>
            </section>
        </div>
    </main>
</template>
