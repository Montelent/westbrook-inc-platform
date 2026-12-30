<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';

type User = { id: number; name: string };
type ExceptionEvent = { uuid: string; event_type: string; note: string | null; occurred_at: string; actor?: { name: string } };
type OperationsException = {
    uuid: string;
    category: string;
    severity: 'low' | 'medium' | 'high' | 'critical';
    status: 'open' | 'in_review' | 'resolved';
    source_type: string;
    source_uuid: string;
    title: string;
    description: string;
    details: Record<string, unknown>;
    resolution_note: string | null;
    created_at: string;
    order?: { uuid: string; order_reference: string; status: string } | null;
    portfolio?: { portfolio_code: string; name: string } | null;
    opener?: { name: string };
    assignee?: { name: string } | null;
    resolver?: { name: string } | null;
    events: ExceptionEvent[];
};
const props = defineProps<{ exceptions: OperationsException[]; users: User[] }>();
const assignForm = useForm({ assigned_to: '' });
function assign(exception: OperationsException) {
    if (!assignForm.assigned_to) return;
    assignForm.post('/trading/exceptions/' + exception.uuid + '/assign', { preserveScroll: true });
}
function resolve(exception: OperationsException) {
    const note = window.prompt('Enter the investigation and resolution note (8+ characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/exceptions/' + exception.uuid + '/resolve', { note }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Trading operations exceptions" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Trading operations exceptions</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Central register for blocked pre-trade checks, quarantined evidence, failed settlements and statement mismatches. Exceptions remain auditable and require a documented resolution.</p>
            </header>

            <section class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Open</p><p class="mt-1 text-2xl font-semibold">{{ exceptions.filter((item) => item.status === 'open').length }}</p></div>
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Under review</p><p class="mt-1 text-2xl font-semibold">{{ exceptions.filter((item) => item.status === 'in_review').length }}</p></div>
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Resolved</p><p class="mt-1 text-2xl font-semibold">{{ exceptions.filter((item) => item.status === 'resolved').length }}</p></div>
            </section>

            <section class="space-y-4">
                <article v-for="exception in exceptions" :key="exception.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0"><p class="font-mono text-xs text-slate-500">{{ exception.category }} · {{ exception.uuid }}</p><h2 class="mt-1 text-lg font-semibold">{{ exception.title }}</h2><p class="mt-1 text-sm text-slate-400">{{ exception.description }}</p></div>
                        <div class="flex gap-2 text-xs"><span class="rounded border border-slate-700 px-2 py-1">{{ exception.severity }}</span><span class="rounded border border-slate-700 px-2 py-1">{{ exception.status }}</span></div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500"><span>Opened {{ exception.created_at }} by {{ exception.opener?.name }}</span><span v-if="exception.portfolio">{{ exception.portfolio.portfolio_code }} · {{ exception.portfolio.name }}</span><a v-if="exception.order" :href="'/trading/orders'" class="text-cyan-300 underline">Order {{ exception.order.order_reference }}</a><span>Assigned: {{ exception.assignee?.name || 'Unassigned' }}</span></div>
                    <div v-if="exception.status !== 'resolved'" class="mt-4 grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                        <select v-model="assignForm.assigned_to" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="">Select investigator</option><option v-for="user in users" :key="user.id" :value="String(user.id)">{{ user.name }}</option></select>
                        <button @click="assign(exception)" :disabled="assignForm.processing || !assignForm.assigned_to" class="rounded border border-indigo-700 px-3 py-2 text-xs text-indigo-300 disabled:opacity-40">Assign</button>
                        <button @click="resolve(exception)" class="rounded bg-emerald-700 px-3 py-2 text-xs">Resolve with note</button>
                    </div>
                    <p v-if="exception.resolution_note" class="mt-3 rounded border border-emerald-900 p-3 text-sm text-emerald-300">Resolution: {{ exception.resolution_note }} <span class="text-xs text-slate-500">· {{ exception.resolver?.name }}</span></p>
                    <div class="mt-4 border-t border-slate-800 pt-3"><h3 class="text-xs font-semibold text-slate-400">Immutable event history</h3><div v-for="event in exception.events" :key="event.uuid" class="mt-2 flex flex-wrap justify-between gap-2 text-xs"><span class="text-slate-300">{{ event.event_type }} · {{ event.note || 'No note' }} · {{ event.actor?.name }}</span><span class="text-slate-500">{{ event.occurred_at }}</span></div></div>
                </article>
                <p v-if="!exceptions.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-400">No trading operations exceptions have been recorded.</p>
            </section>
        </div>
    </main>
</template>
