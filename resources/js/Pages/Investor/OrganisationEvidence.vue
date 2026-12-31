<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Evidence = { uuid: string; evidence_type: string; description: string; storage_reference?: string | null; content_sha256?: string | null; source_reference?: string | null; issued_on?: string | null; expires_on?: string | null; status: string; review_note?: string | null; organisation: { organisation_code: string; legal_name: string }; submitter?: { name: string }; reviewer?: { name: string } };
const props = defineProps<{ evidence: Evidence[]; pendingReviews: Evidence[]; canSubmit: boolean; canReview: boolean }>();
const form = useForm({ organisation_uuid: '', evidence_type: 'incorporation_certificate', description: '', storage_reference: '', content_sha256: '', source_reference: '', issued_on: '', expires_on: '' });
const notes = reactive<Record<string, string>>({});
function submit() {
    if (!form.organisation_uuid) return;
    const uuid = form.organisation_uuid;
    form.transform(({ organisation_uuid, ...data }) => data).post('/investor/organisations/' + uuid + '/evidence', { preserveScroll: true, onSuccess: () => form.reset('description', 'storage_reference', 'content_sha256', 'source_reference', 'issued_on', 'expires_on') });
}
function review(item: Evidence, decision: 'accepted' | 'quarantined' | 'rejected') {
    const note = notes[item.uuid] ?? '';
    if (note.trim().length < 8) return;
    router.post('/investor/management/organisation-evidence/' + item.uuid + '/review', { decision, note }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Institutional organisation evidence" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-6xl space-y-8">
            <header><a href="/investor/evidence-documents" class="ml-4 text-sm text-cyan-300">Secure evidence documents →</a><a href="/investor/evidence-retention" class="ml-4 text-sm text-cyan-300">Evidence retention governance →</a><a href="/investor/organisation-control" class="ml-4 text-sm text-cyan-300">Ownership and control →</a><a href="/investor/organisations" class="text-sm text-emerald-300">← Institutional organisations</a><h1 class="mt-4 text-3xl font-semibold">Organisation evidence register</h1><p class="mt-2 max-w-3xl text-sm text-slate-400">Record evidence metadata and manage independently reviewed private document attachments.</p></header>
            <section v-if="canSubmit" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Submit evidence metadata</h2>
                <p class="mt-1 text-xs text-slate-400">Use the organisation UUID shown in the organisation account workspace. Storage references must resolve only through secured private storage.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <input v-model="form.organisation_uuid" placeholder="Organisation UUID" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
                    <select v-model="form.evidence_type" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm"><option value="incorporation_certificate">Incorporation certificate</option><option value="registration_extract">Registration extract</option><option value="registered_address">Registered address</option><option value="ownership_register">Ownership register</option><option value="board_resolution">Board resolution</option><option value="tax_registration">Tax registration</option><option value="other">Other</option></select>
                    <input v-model="form.description" placeholder="Evidence description" maxlength="180" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm sm:col-span-2" />
                    <input v-model="form.storage_reference" placeholder="Private storage reference (optional)" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
                    <input v-model="form.content_sha256" placeholder="Content SHA-256 (optional)" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" />
                    <input v-model="form.source_reference" placeholder="Issuing authority / source reference" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm sm:col-span-2" />
                    <label class="text-xs text-slate-400">Issue date<input v-model="form.issued_on" type="date" class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Expiry date<input v-model="form.expires_on" type="date" class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 px-3 py-2 text-sm" /></label>
                </div>
                <button :disabled="form.processing" @click="submit" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm font-semibold">Submit for review</button>
            </section>
            <section class="space-y-3"><h2 class="text-xl font-semibold">My organisation evidence</h2><article v-for="item in evidence" :key="item.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><div class="flex flex-wrap justify-between gap-2"><div><p class="text-xs font-mono text-cyan-300">{{ item.organisation.organisation_code }} · {{ item.evidence_type }}</p><h3 class="mt-1 font-semibold">{{ item.description }}</h3><p class="mt-1 text-xs text-slate-400">{{ item.organisation.legal_name }} · Submitted by {{ item.submitter?.name }}</p><p v-if="item.content_sha256" class="mt-1 break-all font-mono text-xs text-slate-500">SHA-256: {{ item.content_sha256 }}</p></div><span class="rounded border border-slate-700 px-2 py-1 text-xs">{{ item.status }}</span></div><p v-if="item.review_note" class="mt-2 text-xs text-slate-400">Review: {{ item.review_note }}</p></article><p v-if="!evidence.length" class="text-sm text-slate-500">No evidence records are available.</p></section>
            <section v-if="canReview" class="space-y-3"><h2 class="text-xl font-semibold">Independent evidence review queue</h2><article v-for="item in pendingReviews" :key="item.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-4"><p class="text-xs font-mono text-amber-300">{{ item.organisation.organisation_code }} · {{ item.evidence_type }}</p><h3 class="mt-1 font-semibold">{{ item.description }}</h3><p class="mt-1 text-xs text-slate-400">{{ item.organisation.legal_name }} · Submitted by {{ item.submitter?.name }}</p><textarea v-model="notes[item.uuid]" rows="2" minlength="8" placeholder="Independent review rationale (8+ characters)" class="mt-3 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea><div class="mt-2 flex flex-wrap gap-2"><button @click="review(item, 'accepted')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Accept metadata</button><button @click="review(item, 'quarantined')" class="rounded bg-amber-700 px-3 py-2 text-xs">Quarantine</button><button @click="review(item, 'rejected')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject</button></div></article><p v-if="!pendingReviews.length" class="text-sm text-slate-500">No evidence is awaiting review.</p></section>
        </div>
    </main>
</template>
