<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Member = { uuid: string; access_role: string; status: string; user?: { id: number; name: string; email: string }; requestedBy?: { name: string } };
type Organisation = { uuid: string; organisation_code: string; legal_name: string; country_code: string; status: string; review_note?: string | null; memberships: Member[] };
type Membership = Member & { organisation: Organisation; reviewer?: { name: string } };
const props = defineProps<{ memberships: Membership[]; accessReviewCycle: string; pendingAccessReviews: Membership[]; pendingOrganisations: Array<Organisation & { creator?: { name: string; email: string } }>; pendingMemberships: Array<Membership>; profileEligible: boolean; permissions: { manageOwn: boolean; review: boolean } }>();
const createForm = useForm({});
const inviteForms = reactive<Record<string, { email: string; access_role: string }>>({});
const reviewNotes = reactive<Record<string, string>>({});
const revokeNotes = reactive<Record<string, string>>({});
function createOrganisation() { createForm.post('/investor/organisations', { preserveScroll: true }); }
function invite(org: Organisation) {
    const form = inviteForms[org.uuid];
    if (!form) return;
    router.post('/investor/organisations/' + org.uuid + '/members', form, { preserveScroll: true, onSuccess: () => { form.email = ''; } });
}
function reviewOrganisation(org: Organisation, decision: 'approve' | 'reject') {
    const note = reviewNotes[org.uuid] ?? '';
    if (note.trim().length < 8) return;
    router.post('/investor/management/organisations/' + org.uuid + '/review', { decision, note }, { preserveScroll: true });
}
function reviewMembership(membership: Membership, decision: 'approve' | 'reject') {
    const note = reviewNotes[membership.uuid] ?? '';
    if (note.trim().length < 8) return;
    router.post('/investor/management/organisation-memberships/' + membership.uuid + '/review', { decision, note }, { preserveScroll: true });
}
function recertify(membership: Membership, decision: 'retain' | 'revoke') {
    const note = reviewNotes['access-' + membership.uuid] ?? '';
    if (note.trim().length < 8) return;
    router.post('/investor/management/organisation-memberships/' + membership.uuid + '/recertify', { decision, note }, { preserveScroll: true });
}
function revoke(membership: Membership) {
    const reason = revokeNotes[membership.uuid] ?? '';
    if (reason.trim().length < 8) return;
    router.post('/investor/organisations/memberships/' + membership.uuid + '/revoke', { reason }, { preserveScroll: true });
}
function inviteForm(uuid: string) {
    if (!inviteForms[uuid]) inviteForms[uuid] = { email: '', access_role: 'viewer' };
    return inviteForms[uuid];
}
</script>

<template>
    <Head title="Institutional organisations" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-6xl space-y-8">
            <header><a href="/investor" class="text-sm text-emerald-300">← Investor portal</a><a href="/investor/organisation-evidence" class="ml-4 text-sm text-cyan-300">Organisation evidence →</a><h1 class="mt-4 text-3xl font-semibold">Institutional organisation accounts</h1><p class="mt-2 max-w-3xl text-sm text-slate-400">Manage organisation-level investor access with separately reviewed membership roles. Access is limited to approved members and approved organisation accounts.</p></header>

            <section v-if="profileEligible && permissions.manageOwn && !memberships.some(m => m.access_role === 'owner')" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Create organisation account</h2><p class="mt-1 text-sm text-slate-400">Available only to an approved institutional investor profile. Management must independently approve the organisation and its primary owner.</p><button :disabled="createForm.processing" @click="createOrganisation" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm font-semibold">Submit organisation account</button></section>

            <section class="space-y-4"><h2 class="text-xl font-semibold">My organisation memberships</h2><article v-for="membership in memberships" :key="membership.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><div class="flex flex-wrap justify-between gap-3"><div><p class="font-mono text-xs text-cyan-300">{{ membership.organisation.organisation_code }} · {{ membership.access_role }}</p><h3 class="mt-1 text-lg font-semibold">{{ membership.organisation.legal_name }}</h3><p class="mt-1 text-xs text-slate-400">{{ membership.organisation.country_code }} · Organisation {{ membership.organisation.status }} · Membership {{ membership.status }}</p></div><span class="rounded border border-slate-700 px-2 py-1 text-xs">{{ membership.status }}</span></div><p v-if="membership.review_note" class="mt-2 text-xs text-slate-400">Review note: {{ membership.review_note }}</p>
                <div v-if="membership.status === 'approved' && membership.organisation.status === 'approved'" class="mt-4 border-t border-slate-800 pt-4"><h4 class="text-sm font-semibold">Authorised organisation members</h4><div class="mt-2 space-y-2"><div v-for="member in membership.organisation.memberships" :key="member.uuid" class="flex flex-wrap items-center justify-between gap-2 text-xs"><span>{{ member.user?.name }} · {{ member.user?.email }}</span><span class="text-slate-400">{{ member.access_role }} · {{ member.status }}</span></div></div>
                    <div v-if="permissions.manageOwn && ['owner','administrator'].includes(membership.access_role)" class="mt-4 rounded-lg border border-slate-800 p-3"><h4 class="text-sm font-semibold">Request member access</h4><p class="mt-1 text-xs text-slate-500">The person must already have an active investor platform account. Management independently approves every request.</p><div class="mt-3 grid gap-2 sm:grid-cols-3"><input v-model="inviteForm(membership.organisation.uuid).email" type="email" placeholder="Existing investor email" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-xs" /><select v-model="inviteForm(membership.organisation.uuid).access_role" class="rounded border border-slate-700 bg-slate-950 px-3 py-2 text-xs"><option value="viewer">Viewer</option><option value="finance_contact">Finance contact</option><option value="administrator">Administrator</option></select><button @click="invite(membership.organisation)" class="rounded bg-indigo-700 px-3 py-2 text-xs">Request access</button></div></div>
                </div>
            </article><p v-if="!memberships.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-500">No organisation memberships are currently associated with your account.</p></section>

            <section v-if="permissions.review" class="space-y-4"><h2 class="text-xl font-semibold">Organisation approval queue</h2><article v-for="org in pendingOrganisations" :key="org.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-5"><p class="font-mono text-xs text-amber-300">{{ org.organisation_code }} · {{ org.country_code }}</p><h3 class="mt-1 text-lg font-semibold">{{ org.legal_name }}</h3><p class="mt-1 text-xs text-slate-400">Submitted by {{ org.creator?.name }} · {{ org.creator?.email }}</p><textarea v-model="reviewNotes[org.uuid]" rows="2" minlength="8" placeholder="Independent review note (8+ characters)" class="mt-3 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea><div class="mt-2 flex gap-2"><button @click="reviewOrganisation(org, 'approve')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Approve</button><button @click="reviewOrganisation(org, 'reject')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject</button></div></article><p v-if="!pendingOrganisations.length" class="text-sm text-slate-500">No organisation accounts awaiting review.</p></section>

            <section v-if="permissions.review" class="space-y-4"><h2 class="text-xl font-semibold">Semiannual access recertification · {{ accessReviewCycle }}</h2><p class="text-sm text-slate-400">Management must confirm continued access or revoke it. Each membership can receive one decision per half-year cycle. Reviews are immutable.</p><article v-for="membership in pendingAccessReviews" :key="'access-' + membership.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h3 class="font-semibold">{{ membership.user?.name }} · {{ membership.user?.email }}</h3><p class="mt-1 text-xs text-slate-400">{{ membership.organisation.legal_name }} · {{ membership.access_role }}</p><textarea v-model="reviewNotes['access-' + membership.uuid]" rows="2" minlength="8" placeholder="Access recertification rationale (8+ characters)" class="mt-3 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea><div class="mt-2 flex gap-2"><button @click="recertify(membership, 'retain')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Retain access</button><button v-if="membership.access_role !== 'owner'" @click="recertify(membership, 'revoke')" class="rounded bg-rose-800 px-3 py-2 text-xs">Revoke access</button></div></article><p v-if="!pendingAccessReviews.length" class="text-sm text-slate-500">All approved memberships have been reviewed in this cycle.</p></section>

            <section v-if="permissions.review" class="space-y-4"><h2 class="text-xl font-semibold">Membership approval queue</h2><article v-for="membership in pendingMemberships" :key="membership.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h3 class="font-semibold">{{ membership.user?.name }} · {{ membership.user?.email }}</h3><p class="mt-1 text-xs text-slate-400">{{ membership.organisation.legal_name }} · Requested role: {{ membership.access_role }} · Requested by {{ membership.requestedBy?.name }}</p><textarea v-model="reviewNotes[membership.uuid]" rows="2" minlength="8" placeholder="Independent review note (8+ characters)" class="mt-3 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea><div class="mt-2 flex gap-2"><button @click="reviewMembership(membership, 'approve')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Approve member</button><button @click="reviewMembership(membership, 'reject')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject request</button></div></article><p v-if="!pendingMemberships.length" class="text-sm text-slate-500">No membership requests awaiting review.</p></section>
        </div>
    </main>
</template>
