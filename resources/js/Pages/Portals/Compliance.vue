<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type UserSummary = { id: number; name: string; email: string };
type CaseNote = { uuid: string; body: string; created_at: string; author?: UserSummary };
type ComplianceCase = {
    uuid: string; case_code: string; category: string; subject_type: string; subject_reference: string;
    title: string; summary: string; severity: string; status: string; created_by: number;
    assigned_to: number | null; assigned_at: string | null; assignment_note: string | null;
    closed_by: number | null; closed_at: string | null; closure_note: string | null; created_at: string;
    creator?: UserSummary; assignee?: UserSummary; assigner?: UserSummary; closer?: UserSummary; notes: CaseNote[];
};
const props = defineProps<{
    cases: ComplianceCase[];
    assignees: UserSummary[];
    currentUserId: number;
    filters: { category?: string | null; severity?: string | null; status?: string | null };
    permissions: { create: boolean; assign: boolean; manage: boolean; note: boolean; close: boolean; tradeClearance?: boolean };
}>();

const form = useForm({
    category: 'other',
    subject_type: 'platform',
    subject_reference: '',
    title: '',
    summary: '',
    severity: 'medium',
});
const filters = useForm({
    category: props.filters.category || '',
    severity: props.filters.severity || '',
    status: props.filters.status || '',
});
const selectedAssignees = reactive<Record<string, string>>({});
function createCase() {
    form.post('/compliance/cases', { onSuccess: () => form.reset('subject_reference', 'title', 'summary') });
}
function assignCase(uuid: string) {
    const assignedTo = selectedAssignees[uuid];
    if (!assignedTo) return;
    const note = window.prompt('Enter the reason for assigning this case (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/compliance/cases/' + uuid + '/assign', { assigned_to: Number(assignedTo), note });
}
function addNote(uuid: string) {
    const body = window.prompt('Add an internal case note (minimum 8 characters):');
    if (!body || body.trim().length < 8) return;
    router.post('/compliance/cases/' + uuid + '/notes', { body });
}
function progressCase(uuid: string, status: 'in_review' | 'awaiting_information' | 'resolved') {
    const note = window.prompt('Enter the reason for this status change (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/compliance/cases/' + uuid + '/progress', { status, note });
}
function closeCase(uuid: string) {
    const note = window.prompt('Enter the independent closure review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/compliance/cases/' + uuid + '/close', { note });
}
function applyFilters() { router.get('/compliance', filters.data(), { preserveState: true, preserveScroll: true }); }
function clearFilters() { filters.reset(); router.get('/compliance', {}, { preserveState: true, preserveScroll: true }); }
function humanize(value: string) { return value.replaceAll('_', ' '); }
</script>

<template>
    <Head title="Compliance case management" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Phase 2 · Step 15</p>
                <h1 class="mt-2 text-3xl font-semibold">Compliance case management</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Internal case register, assignment, documented progress and independent closure review.</p>
                <p class="mt-2 rounded-lg border border-amber-900/70 bg-amber-950/30 p-3 text-xs text-amber-200">This workspace does not determine regulatory obligations or perform KYC, AML or sanctions screening. Do not enter identity documents, passwords, payment details or unnecessary personal data. Use an opaque internal subject reference.</p>
                <a href="/notifications" class="mt-3 inline-flex text-xs text-emerald-300 hover:underline">Open notifications →</a>
                <a v-if="permissions.tradeClearance" href="/trading/compliance-clearances" class="mt-3 inline-flex text-xs text-cyan-300 hover:underline">Trade order compliance clearances →</a>
            </header>

            <section v-if="permissions.create" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Open a compliance case</h2>
                <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="createCase">
                    <label class="text-xs text-slate-400">Category<select v-model="form.category" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="kyc_review">KYC review</option><option value="aml_review">AML review</option><option value="sanctions_screening">Sanctions screening</option><option value="complaint">Complaint</option><option value="transaction_review">Transaction review</option><option value="operational">Operational</option><option value="regulatory">Regulatory</option><option value="other">Other</option></select></label>
                    <label class="text-xs text-slate-400">Subject type<select v-model="form.subject_type" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="investor">Investor</option><option value="trader">Trader</option><option value="staff">Staff</option><option value="transaction">Transaction</option><option value="portfolio">Portfolio</option><option value="platform">Platform</option><option value="other">Other</option></select></label>
                    <label class="text-xs text-slate-400">Opaque subject reference<input v-model="form.subject_reference" required maxlength="120" placeholder="e.g. internal case or record ID" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Severity<select v-model="form.severity" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Case title<input v-model="form.title" required minlength="5" maxlength="180" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Case summary<textarea v-model="form.summary" required minlength="12" maxlength="2000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <div class="flex justify-end md:col-span-2"><button :disabled="form.processing" class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">Create case</button></div>
                </form>
            </section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-semibold">Compliance case register</h2><span class="text-xs text-slate-500">Latest 100 cases</span></div>
                <form class="mt-4 grid gap-3 sm:grid-cols-3" @submit.prevent="applyFilters">
                    <label class="text-xs text-slate-400">Category<select v-model="filters.category" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All categories</option><option value="kyc_review">KYC review</option><option value="aml_review">AML review</option><option value="sanctions_screening">Sanctions screening</option><option value="complaint">Complaint</option><option value="transaction_review">Transaction review</option><option value="operational">Operational</option><option value="regulatory">Regulatory</option><option value="other">Other</option></select></label>
                    <label class="text-xs text-slate-400">Severity<select v-model="filters.severity" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All severities</option><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
                    <label class="text-xs text-slate-400">Status<select v-model="filters.status" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All statuses</option><option value="open">Open</option><option value="in_review">In review</option><option value="awaiting_information">Awaiting information</option><option value="resolved">Resolved</option><option value="closed">Closed</option></select></label>
                    <div class="flex gap-2 sm:col-span-3"><button class="rounded bg-emerald-400 px-4 py-2 text-xs font-semibold text-slate-950">Apply filters</button><button type="button" @click="clearFilters" class="rounded border border-slate-700 px-4 py-2 text-xs">Clear</button></div>
                </form>
                <div class="mt-5 space-y-4">
                    <article v-for="item in cases" :key="item.uuid" class="rounded-xl border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="text-xs text-emerald-300">{{ item.case_code }} · {{ humanize(item.category) }}</p><h3 class="mt-1 text-base font-semibold">{{ item.title }}</h3><p class="mt-1 text-xs text-slate-400">{{ humanize(item.subject_type) }} · {{ item.subject_reference }}</p></div>
                            <div class="flex gap-2 text-xs"><span class="rounded-full border border-slate-700 px-3 py-1 capitalize">{{ item.severity }}</span><span class="rounded-full border border-slate-700 px-3 py-1 capitalize">{{ humanize(item.status) }}</span></div>
                        </div>
                        <p class="mt-3 whitespace-pre-wrap text-sm text-slate-300">{{ item.summary }}</p>
                        <div class="mt-3 grid gap-2 text-xs text-slate-500 sm:grid-cols-2 lg:grid-cols-3">
                            <p>Created by: {{ item.creator?.name }}</p><p>Assigned to: {{ item.assignee?.name || 'Unassigned' }}</p><p>Created: {{ item.created_at }}</p>
                            <p v-if="item.closed_by">Closed by: {{ item.closer?.name }} · {{ item.closed_at }}</p>
                            <p v-if="item.closure_note" class="sm:col-span-2 lg:col-span-3">Closure note: {{ item.closure_note }}</p>
                        </div>

                        <div v-if="permissions.assign && item.status !== 'closed'" class="mt-4 flex flex-wrap gap-2 border-t border-slate-800 pt-3">
                            <select v-model="selectedAssignees[item.uuid]" class="min-w-0 flex-1 rounded border border-slate-700 bg-slate-900 p-2 text-xs"><option value="">Assign to compliance officer</option><option v-for="person in assignees" :key="person.id" :value="String(person.id)">{{ person.name }} · {{ person.email }}</option></select>
                            <button @click="assignCase(item.uuid)" class="rounded border border-emerald-800 px-3 py-2 text-xs text-emerald-300">Assign case</button>
                        </div>

                        <div v-if="permissions.manage && item.assigned_to === currentUserId && item.status !== 'closed'" class="mt-3 flex flex-wrap gap-2">
                            <button v-if="item.status === 'open'" @click="progressCase(item.uuid, 'in_review')" class="rounded border border-slate-700 px-3 py-1.5 text-xs">Start review</button>
                            <button v-if="item.status === 'in_review'" @click="progressCase(item.uuid, 'awaiting_information')" class="rounded border border-amber-800 px-3 py-1.5 text-xs text-amber-300">Await information</button>
                            <button v-if="item.status === 'awaiting_information'" @click="progressCase(item.uuid, 'in_review')" class="rounded border border-slate-700 px-3 py-1.5 text-xs">Resume review</button>
                            <button v-if="['in_review', 'awaiting_information'].includes(item.status)" @click="progressCase(item.uuid, 'resolved')" class="rounded border border-emerald-800 px-3 py-1.5 text-xs text-emerald-300">Mark resolved</button>
                        </div>

                        <div v-if="permissions.close && item.status === 'resolved' && item.created_by !== currentUserId && item.assigned_to !== currentUserId" class="mt-3"><button @click="closeCase(item.uuid)" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Independent closure review</button></div>
                        <div v-if="permissions.note && item.status !== 'closed'" class="mt-3"><button @click="addNote(item.uuid)" class="rounded border border-slate-700 px-3 py-1.5 text-xs">Add internal note</button></div>

                        <div class="mt-4 border-t border-slate-800 pt-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Internal case notes</h4>
                            <div class="mt-2 space-y-2">
                                <div v-for="note in item.notes" :key="note.uuid" class="rounded bg-slate-900 p-3"><p class="whitespace-pre-wrap text-sm text-slate-300">{{ note.body }}</p><p class="mt-1 text-[10px] text-slate-500">{{ note.author?.name }} · {{ note.created_at }}</p></div>
                                <p v-if="!item.notes.length" class="text-xs text-slate-600">No internal notes yet.</p>
                            </div>
                        </div>
                    </article>
                    <p v-if="!cases.length" class="text-sm text-slate-500">No compliance cases match these filters.</p>
                </div>
            </section>
        </div>
    </main>
</template>
