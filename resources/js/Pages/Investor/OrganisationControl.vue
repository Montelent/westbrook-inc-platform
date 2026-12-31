<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Declaration = { uuid: string; party_type: string; legal_name: string; identifier_reference?: string | null; country_code?: string | null; ownership_percentage?: string | null; control_basis?: string | null; effective_from?: string | null; effective_to?: string | null; status: string; review_note?: string | null; organisation: { organisation_code: string; legal_name: string }; declarant?: { name: string } };
defineProps<{ declarations: Declaration[]; pendingReviews: Declaration[]; canDeclare: boolean; canReview: boolean }>();
const form = useForm({ organisation_uuid: '', party_type: 'beneficial_owner', legal_name: '', identifier_reference: '', country_code: '', ownership_percentage: '', control_basis: '', effective_from: '', effective_to: '', supporting_evidence_uuid: '' });
const notes = reactive<Record<string, string>>({});
function submit() {
    if (!form.organisation_uuid) return;
    const uuid = form.organisation_uuid;
    form.transform(({ organisation_uuid, ...data }) => data).post('/investor/organisations/' + uuid + '/control-parties', { preserveScroll: true, onSuccess: () => form.reset('legal_name','identifier_reference','country_code','ownership_percentage','control_basis','effective_from','effective_to','supporting_evidence_uuid') });
}
function review(item: Declaration, decision: 'accepted' | 'quarantined' | 'rejected') {
    const note = notes[item.uuid] ?? '';
    if (note.trim().length < 8) return;
    router.post('/investor/management/organisation-control/' + item.uuid + '/review', { decision, note }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Institutional ownership and control" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8"><div class="mx-auto max-w-6xl space-y-8">
        <header><div class="flex flex-wrap gap-4"><a href="/investor/organisation-evidence" class="text-sm text-emerald-300">← Organisation evidence</a><a href="/investor/ownership-changes" class="text-sm text-cyan-300">Ownership change management →</a></div><h1 class="mt-4 text-3xl font-semibold">Ownership and control register</h1><p class="mt-2 text-sm text-slate-400">Declare beneficial owners, directors, authorised representatives and controllers. These are declarations pending internal review, not verified legal identities.</p></header>
        <section v-if="canDeclare" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Submit a declaration</h2><div class="mt-4 grid gap-3 sm:grid-cols-2">
            <input v-model="form.organisation_uuid" placeholder="Organisation UUID" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
            <select v-model="form.party_type" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm"><option value="beneficial_owner">Beneficial owner</option><option value="director">Director</option><option value="authorised_representative">Authorised representative</option><option value="controller">Controller</option></select>
            <input v-model="form.legal_name" placeholder="Full legal name" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
            <input v-model="form.identifier_reference" placeholder="Identifier reference (encrypted)" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
            <input v-model="form.country_code" placeholder="Country code (e.g. NG)" maxlength="2" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
            <input v-model="form.ownership_percentage" type="number" min="0.0001" max="100" step="0.0001" placeholder="Ownership percentage (beneficial owner)" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
            <input v-model="form.control_basis" placeholder="Control basis / role details" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm sm:col-span-2" />
            <label class="text-xs text-slate-400">Effective from<input v-model="form.effective_from" type="date" class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" /></label>
            <label class="text-xs text-slate-400">Effective to<input v-model="form.effective_to" type="date" class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" /></label>
            <input v-model="form.supporting_evidence_uuid" placeholder="Accepted supporting evidence UUID (optional)" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm sm:col-span-2" />
        </div><button :disabled="form.processing" @click="submit" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm font-semibold">Submit declaration</button></section>
        <section class="space-y-3"><h2 class="text-xl font-semibold">Organisation declarations</h2><article v-for="item in declarations" :key="item.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><div class="flex flex-wrap justify-between gap-2"><div><p class="text-xs font-mono text-cyan-300">{{ item.organisation.organisation_code }} · {{ item.party_type }}</p><h3 class="mt-1 font-semibold">{{ item.legal_name }}</h3><p class="mt-1 text-xs text-slate-400">{{ item.organisation.legal_name }} · {{ item.country_code || 'Country not supplied' }}</p><p v-if="item.ownership_percentage" class="mt-1 text-sm">Declared ownership: {{ item.ownership_percentage }}%</p><p v-if="item.control_basis" class="mt-1 text-xs text-slate-400">{{ item.control_basis }}</p></div><span class="rounded border border-slate-700 px-2 py-1 text-xs">{{ item.status }}</span></div><p v-if="item.review_note" class="mt-2 text-xs text-slate-400">Review: {{ item.review_note }}</p></article><p v-if="!declarations.length" class="text-sm text-slate-500">No declarations are available.</p></section>
        <section v-if="canReview" class="space-y-3"><h2 class="text-xl font-semibold">Independent review queue</h2><article v-for="item in pendingReviews" :key="item.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-4"><p class="text-xs font-mono text-amber-300">{{ item.organisation.organisation_code }} · {{ item.party_type }}</p><h3 class="mt-1 font-semibold">{{ item.legal_name }}</h3><p class="mt-1 text-xs text-slate-400">{{ item.organisation.legal_name }} · Declared by {{ item.declarant?.name }}</p><p v-if="item.ownership_percentage" class="mt-1 text-sm">Declared ownership: {{ item.ownership_percentage }}%</p><textarea v-model="notes[item.uuid]" rows="2" placeholder="Review rationale (8+ characters)" class="mt-3 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea><div class="mt-2 flex flex-wrap gap-2"><button @click="review(item,'accepted')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Accept declaration</button><button @click="review(item,'quarantined')" class="rounded bg-amber-700 px-3 py-2 text-xs">Quarantine</button><button @click="review(item,'rejected')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject</button></div></article><p v-if="!pendingReviews.length" class="text-sm text-slate-500">No declarations await review.</p></section>
    </div></main>
</template>
