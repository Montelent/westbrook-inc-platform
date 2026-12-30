<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

type UserSummary = { id: number; name: string; email?: string };
type TraderProfile = {
    id: number; uuid: string; trader_code: string; user_id: number; specialization: string;
    experience_summary: string; strategy_description: string; status: string;
    review_note: string | null; suspension_reason: string | null;
    user?: UserSummary; reviewer?: UserSummary | null;
};
type Mandate = {
    id: number; uuid: string; mandate_code: string; name: string; description: string;
    strategy_reference: string | null; permitted_instruments: string[];
    effective_from: string; effective_to: string | null; status: string;
    assignments_count?: number; creator?: UserSummary; reviewer?: UserSummary | null;
};
type PortfolioSummary = { id: number; uuid: string; portfolio_code: string; name: string; base_currency_code: string; status?: string };
type Assignment = {
    id: number; uuid: string; effective_from: string; effective_to: string | null; status: string; portfolio?: PortfolioSummary | null;
    profile?: TraderProfile & { user?: UserSummary };
    mandate?: Mandate;
    creator?: UserSummary; reviewer?: UserSummary | null; review_note?: string | null;
};
const props = defineProps<{
    profile: TraderProfile | null;
    myAssignments: Assignment[];
    managementProfiles: TraderProfile[];
    mandates: Mandate[];
    portfolios: PortfolioSummary[];
    managementAssignments: Assignment[];
    permissions: {
        createProfile: boolean; submitProfile: boolean; managementRead: boolean;
        profileReview: boolean; profileSuspend: boolean; mandateManage: boolean;
        mandateReview: boolean; assignmentManage: boolean; assignmentReview: boolean;
    };
}>();

const profileForm = useForm({ specialization: '', experience_summary: '', strategy_description: '' });
const draftProfileForm = useForm({ specialization: props.profile?.specialization ?? '', experience_summary: props.profile?.experience_summary ?? '', strategy_description: props.profile?.strategy_description ?? '', note: '' });
const editingMandateUuid = ref<string | null>(null);
const editingAssignmentUuid = ref<string | null>(null);
const revisionForm = useForm({ specialization: '', experience_summary: '', strategy_description: '', note: '' });
const mandateForm = useForm({
    mandate_code: '', name: '', description: '', strategy_reference: '',
    permitted_instruments: '', effective_from: '', effective_to: '',
});
const assignmentForm = useForm({ profile_uuid: '', mandate_uuid: '', portfolio_uuid: '', effective_from: '', effective_to: '' });

watch(() => props.profile, (profile) => {
    if (!profile) return;
    draftProfileForm.specialization = profile.specialization;
    draftProfileForm.experience_summary = profile.experience_summary;
    draftProfileForm.strategy_description = profile.strategy_description;
    revisionForm.specialization = profile.specialization;
    revisionForm.experience_summary = profile.experience_summary;
    revisionForm.strategy_description = profile.strategy_description;
}, { immediate: true });

function createProfile() { profileForm.post('/trading/profile'); }
function reviseProfile() {
    if (!props.profile) return;
    revisionForm.post('/trading/profile/' + props.profile.uuid + '/revise');
}
function updateDraftProfile() { if (props.profile) draftProfileForm.put('/trading/profile/' + props.profile.uuid + '/draft'); }
function submitProfile() {
    if (props.profile) router.post('/trading/profile/' + props.profile.uuid + '/submit', {});
}
function reviewProfile(uuid: string, decision: 'approve' | 'reject') {
    const note = window.prompt('Enter the independent profile review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/management/profiles/' + uuid + '/review', { decision, note });
}
function suspendProfile(uuid: string) {
    const reason = window.prompt('Enter the suspension reason (minimum 8 characters):');
    if (!reason || reason.trim().length < 8) return;
    router.post('/trading/management/profiles/' + uuid + '/suspend', { reason });
}
function editMandate(item: Mandate) {
    editingMandateUuid.value = item.uuid;
    mandateForm.mandate_code = item.mandate_code;
    mandateForm.name = item.name;
    mandateForm.description = item.description;
    mandateForm.strategy_reference = item.strategy_reference || '';
    mandateForm.permitted_instruments = item.permitted_instruments.join(', ');
    mandateForm.effective_from = item.effective_from.slice(0, 10);
    mandateForm.effective_to = item.effective_to?.slice(0, 10) || '';
}
function createMandate() {
    const instruments = mandateForm.permitted_instruments.split(',').map((item) => item.trim()).filter(Boolean);
    if (editingMandateUuid.value) {
        const note = window.prompt('Enter the draft update note (minimum 8 characters):');
        if (!note || note.trim().length < 8) return;
        router.put('/trading/management/mandates/' + editingMandateUuid.value + '/draft', {
            name: mandateForm.name, description: mandateForm.description,
            strategy_reference: mandateForm.strategy_reference, permitted_instruments: instruments,
            effective_from: mandateForm.effective_from, effective_to: mandateForm.effective_to, note,
        }, { onSuccess: () => { mandateForm.reset(); editingMandateUuid.value = null; } });
        return;
    }
    router.post('/trading/management/mandates', {
        ...mandateForm.data(),
        mandate_code: mandateForm.mandate_code.toUpperCase(),
        permitted_instruments: instruments,
    }, { onSuccess: () => mandateForm.reset() });
}
function submitMandate(uuid: string) { router.post('/trading/management/mandates/' + uuid + '/submit', {}); }
function reviewMandate(uuid: string, decision: 'approve' | 'reject') {
    const note = window.prompt('Enter the independent mandate review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/management/mandates/' + uuid + '/review', { decision, note });
}
function retireMandate(uuid: string) {
    const reason = window.prompt('Revoke all active assignments first. Enter the mandate retirement reason:');
    if (!reason || reason.trim().length < 8) return;
    router.post('/trading/management/mandates/' + uuid + '/retire', { reason });
}
function editAssignment(item: Assignment) {
    editingAssignmentUuid.value = item.uuid;
    assignmentForm.profile_uuid = item.profile?.uuid || '';
    assignmentForm.mandate_uuid = item.mandate?.uuid || '';
    assignmentForm.portfolio_uuid = item.portfolio?.uuid || '';
    assignmentForm.effective_from = item.effective_from.slice(0, 10);
    assignmentForm.effective_to = item.effective_to?.slice(0, 10) || '';
}
function createAssignment() {
    if (editingAssignmentUuid.value) {
        const note = window.prompt('Enter the draft update note (minimum 8 characters):');
        if (!note || note.trim().length < 8) return;
        router.put('/trading/management/assignments/' + editingAssignmentUuid.value + '/draft', {
            ...assignmentForm.data(), note,
        }, { onSuccess: () => { assignmentForm.reset(); editingAssignmentUuid.value = null; } });
        return;
    }
    assignmentForm.post('/trading/management/assignments', { onSuccess: () => assignmentForm.reset() });
}
function submitAssignment(uuid: string) { router.post('/trading/management/assignments/' + uuid + '/submit', {}); }
function reviewAssignment(uuid: string, decision: 'approve' | 'reject') {
    const note = window.prompt('Enter the independent assignment review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/management/assignments/' + uuid + '/review', { decision, note });
}
function revokeAssignment(uuid: string) {
    const reason = window.prompt('Enter the assignment revocation reason (minimum 8 characters):');
    if (!reason || reason.trim().length < 8) return;
    router.post('/trading/management/assignments/' + uuid + '/revoke', { reason });
}
</script>

<template>
    <Head title="Trader portal" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Phase 2</p>
                <h1 class="mt-2 text-3xl font-semibold">Trader portal</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Controlled trader identity, portfolio-bound mandate assignments and activity reporting. This workspace does not execute trades, allocate investor capital or calculate performance.</p>
                <p class="mt-2 text-xs text-amber-300">Traders see only their own profile and active mandate assignments. Management actions require separate permissions and independent review.</p>
                <div class="mt-4 flex flex-wrap gap-2"><a href="/market-calendar" class="inline-flex rounded border border-cyan-700 px-4 py-2 text-sm text-cyan-300 hover:bg-cyan-950">Market calendar →</a><a href="/trading/orders" class="inline-flex rounded border border-indigo-700 px-4 py-2 text-sm text-indigo-300 hover:bg-indigo-950">Trade order instructions →</a><a href="/trading/activity" class="inline-flex rounded border border-emerald-700 px-4 py-2 text-sm text-emerald-300 hover:bg-emerald-950">Open trader activity register →</a><a href="/notifications" class="inline-flex rounded border border-slate-700 px-4 py-2 text-sm text-slate-300">Notifications</a></div>
            </header>

            <section v-if="permissions.createProfile && !profile" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Create your trader profile</h2>
                <p class="mt-1 text-xs text-slate-400">Your internal trader identifier is generated by the platform. Management must approve your profile before mandates can be assigned.</p>
                <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="createProfile">
                    <label class="text-xs text-slate-400">Specialisation<input v-model="profileForm.specialization" required maxlength="120" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Experience summary<textarea v-model="profileForm.experience_summary" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Strategy description<textarea v-model="profileForm.strategy_description" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <div class="md:col-span-2 flex justify-end"><button :disabled="profileForm.processing" class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">Save profile draft</button></div>
                </form>
            </section>

            <section v-if="profile" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h2 class="text-lg font-semibold">My trader profile</h2><p class="mt-1 text-xs text-slate-400">{{ profile.trader_code }}</p></div>
                    <span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ profile.status.replace('_', ' ') }}</span>
                </div>
                <div class="mt-4 grid gap-3 text-sm md:grid-cols-2">
                    <p><span class="text-slate-500">Specialisation:</span> {{ profile.specialization }}</p>
                    <p><span class="text-slate-500">Experience:</span> {{ profile.experience_summary }}</p>
                    <p class="md:col-span-2"><span class="text-slate-500">Strategy:</span> {{ profile.strategy_description }}</p>
                    <p v-if="profile.reviewer" class="text-xs text-slate-500">Reviewed by {{ profile.reviewer.name }} · {{ profile.review_note }}</p>
                    <p v-if="profile.suspension_reason" class="text-xs text-rose-300 md:col-span-2">Suspension reason: {{ profile.suspension_reason }}</p>
                </div>
                <div v-if="profile.status === 'rejected' && permissions.createProfile" class="mt-5 border-t border-slate-800 pt-4">
                    <h3 class="font-medium">Revise rejected profile</h3>
                    <form class="mt-3 grid gap-3 md:grid-cols-2" @submit.prevent="reviseProfile">
                        <label class="text-xs text-slate-400">Specialisation<input v-model="revisionForm.specialization" required maxlength="120" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Experience summary<textarea v-model="revisionForm.experience_summary" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400 md:col-span-2">Strategy description<textarea v-model="revisionForm.strategy_description" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400 md:col-span-2">Revision note<textarea v-model="revisionForm.note" required minlength="8" maxlength="500" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <div class="md:col-span-2 flex justify-end"><button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Save revised draft</button></div>
                    </form>
                </div>
                <div v-if="profile.status === 'draft'" class="mt-5 border-t border-slate-800 pt-4">
                    <h3 class="font-medium">Update draft profile</h3>
                    <form class="mt-3 grid gap-3 md:grid-cols-2" @submit.prevent="updateDraftProfile">
                        <label class="text-xs text-slate-400">Specialisation<input v-model="draftProfileForm.specialization" required maxlength="120" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Experience summary<textarea v-model="draftProfileForm.experience_summary" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400 md:col-span-2">Strategy description<textarea v-model="draftProfileForm.strategy_description" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400 md:col-span-2">Update note<textarea v-model="draftProfileForm.note" required minlength="8" maxlength="500" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <div class="md:col-span-2 flex flex-wrap justify-end gap-2">
                            <button v-if="permissions.submitProfile" type="button" @click="submitProfile" class="rounded border border-emerald-700 px-4 py-2 text-sm text-emerald-300">Submit for management review</button>
                            <button class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950">Save draft changes</button>
                        </div>
                    </form>
                </div>
            </section>

            <section v-if="profile?.status === 'approved'" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">My active mandate assignments</h2>
                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <article v-for="assignment in myAssignments" :key="assignment.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <p class="font-semibold">{{ assignment.mandate?.name }}</p>
                        <p class="mt-1 text-xs text-emerald-300">{{ assignment.mandate?.mandate_code }}</p><p class="mt-1 text-xs text-cyan-300">Portfolio: {{ assignment.portfolio?.portfolio_code }} · {{ assignment.portfolio?.name }}</p>
                        <p class="mt-2 text-sm text-slate-300">{{ assignment.mandate?.description }}</p>
                        <p class="mt-2 text-xs text-slate-400">Permitted instruments: {{ assignment.mandate?.permitted_instruments.join(', ') }}</p>
                        <p class="mt-1 text-xs text-slate-500">Assignment period: {{ assignment.effective_from }} to {{ assignment.effective_to || 'Open-ended' }}</p>
                    </article>
                    <p v-if="!myAssignments.length" class="text-sm text-slate-500">No active mandates are assigned to your profile.</p>
                </div>
            </section>

            <section v-if="permissions.managementRead" class="space-y-8">
                <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">Trader profile register</h2>
                    <div class="mt-4 space-y-3">
                        <article v-for="item in managementProfiles" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-semibold">{{ item.trader_code }} · {{ item.user?.name }}</p><p class="text-xs text-slate-400">{{ item.user?.email }} · {{ item.specialization }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ item.status.replace('_', ' ') }}</span></div>
                            <p class="mt-2 text-sm text-slate-300">{{ item.strategy_description }}</p>
                            <p v-if="item.review_note" class="mt-1 text-xs text-slate-500">Review: {{ item.review_note }}</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button v-if="permissions.profileReview && item.status === 'in_review'" @click="reviewProfile(item.uuid, 'approve')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Approve</button>
                                <button v-if="permissions.profileReview && item.status === 'in_review'" @click="reviewProfile(item.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject</button>
                                <button v-if="permissions.profileSuspend && item.status === 'approved'" @click="suspendProfile(item.uuid)" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Suspend</button>
                            </div>
                        </article>
                        <p v-if="!managementProfiles.length" class="text-sm text-slate-500">No trader profiles have been submitted.</p>
                    </div>
                </section>

                <section v-if="permissions.mandateManage" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">{{ editingMandateUuid ? 'Edit trading mandate draft' : 'Create a trading mandate' }}</h2>
                    <p class="mt-1 text-xs text-slate-400">Mandates define permitted instruments and effective dates. They do not allocate investor capital or authorise trade execution.</p>
                    <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="createMandate">
                        <label v-if="!editingMandateUuid" class="text-xs text-slate-400">Mandate code<input v-model="mandateForm.mandate_code" required maxlength="80" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Mandate name<input v-model="mandateForm.name" required maxlength="160" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400 md:col-span-2">Description<textarea v-model="mandateForm.description" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Strategy reference<input v-model="mandateForm.strategy_reference" maxlength="160" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Permitted instruments (comma-separated)<input v-model="mandateForm.permitted_instruments" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" placeholder="Equities, Bonds, FX" /></label>
                        <label class="text-xs text-slate-400">Effective from<input v-model="mandateForm.effective_from" type="date" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Effective to<input v-model="mandateForm.effective_to" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <div class="md:col-span-2 flex justify-end gap-2"><button v-if="editingMandateUuid" type="button" @click="editingMandateUuid = null; mandateForm.reset()" class="rounded border border-slate-700 px-4 py-2 text-sm">Cancel edit</button><button class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950">{{ editingMandateUuid ? 'Update mandate draft' : 'Save mandate draft' }}</button></div>
                    </form>
                </section>

                <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">Mandate register</h2>
                    <div class="mt-4 space-y-3">
                        <article v-for="item in mandates" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                            <div class="flex flex-wrap justify-between gap-3"><div><p class="font-semibold">{{ item.mandate_code }} · {{ item.name }}</p><p class="text-xs text-slate-400">{{ item.permitted_instruments.join(', ') }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ item.status.replace('_', ' ') }}</span></div>
                            <p class="mt-2 text-sm text-slate-300">{{ item.description }}</p>
                            <p class="mt-1 text-xs text-slate-500">Effective {{ item.effective_from }} to {{ item.effective_to || 'Open-ended' }} · Assignments: {{ item.assignments_count || 0 }}</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button v-if="permissions.mandateManage && item.status === 'draft'" @click="editMandate(item)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Edit draft</button>
                                <button v-if="permissions.mandateManage && item.status === 'draft'" @click="submitMandate(item.uuid)" class="rounded border border-amber-700 px-3 py-1.5 text-xs text-amber-300">Submit for review</button>
                                <button v-if="permissions.mandateReview && item.status === 'in_review'" @click="reviewMandate(item.uuid, 'approve')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Approve</button>
                                <button v-if="permissions.mandateReview && item.status === 'in_review'" @click="reviewMandate(item.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject</button>
                                <button v-if="permissions.mandateManage && item.status === 'approved'" @click="retireMandate(item.uuid)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Retire</button>
                            </div>
                        </article>
                        <p v-if="!mandates.length" class="text-sm text-slate-500">No trading mandates have been defined.</p>
                    </div>
                </section>

                <section v-if="permissions.assignmentManage" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">{{ editingAssignmentUuid ? 'Edit assignment draft' : 'Assign a mandate to a trader' }}</h2>
                    <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="createAssignment">
                        <label class="text-xs text-slate-400">Approved trader profile<select v-model="assignmentForm.profile_uuid" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select trader</option><option v-for="item in managementProfiles.filter((p) => p.status === 'approved')" :key="item.uuid" :value="item.uuid">{{ item.trader_code }} · {{ item.user?.name }}</option></select></label>
                        <label class="text-xs text-slate-400">Approved mandate<select v-model="assignmentForm.mandate_uuid" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select mandate</option><option v-for="item in mandates.filter((m) => m.status === 'approved')" :key="item.uuid" :value="item.uuid">{{ item.mandate_code }} · {{ item.name }}</option></select></label>
                        <label class="text-xs text-slate-400">Active portfolio<select v-model="assignmentForm.portfolio_uuid" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select portfolio</option><option v-for="item in portfolios" :key="item.uuid" :value="item.uuid">{{ item.portfolio_code }} · {{ item.name }} ({{ item.base_currency_code }})</option></select></label>
                        <label class="text-xs text-slate-400">Assignment starts<input v-model="assignmentForm.effective_from" type="date" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Assignment ends (optional)<input v-model="assignmentForm.effective_to" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <div class="md:col-span-2 flex justify-end gap-2"><button v-if="editingAssignmentUuid" type="button" @click="editingAssignmentUuid = null; assignmentForm.reset()" class="rounded border border-slate-700 px-4 py-2 text-sm">Cancel edit</button><button class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950">{{ editingAssignmentUuid ? 'Update assignment draft' : 'Save assignment draft' }}</button></div>
                    </form>
                </section>

                <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">Mandate assignment register</h2>
                    <div class="mt-4 space-y-3">
                        <article v-for="item in managementAssignments" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                            <div class="flex flex-wrap justify-between gap-3"><div><p class="font-semibold">{{ item.profile?.trader_code }} · {{ item.profile?.user?.name }}</p><p class="text-xs text-slate-400">{{ item.mandate?.mandate_code }} · {{ item.mandate?.name }}</p><p class="mt-1 text-xs text-cyan-300">Portfolio: {{ item.portfolio?.portfolio_code || 'Not portfolio-bound' }} · {{ item.portfolio?.name || 'Legacy assignment' }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ item.status.replace('_', ' ') }}</span></div>
                            <p class="mt-1 text-xs text-slate-500">Effective {{ item.effective_from }} to {{ item.effective_to || 'Open-ended' }} · Maker {{ item.creator?.name || '—' }} · Reviewer {{ item.reviewer?.name || '—' }}</p>
                            <p v-if="item.review_note" class="mt-1 text-xs text-slate-400">{{ item.review_note }}</p>
                            <p v-if="item.profile?.status === 'suspended'" class="mt-1 text-xs text-rose-300">Trader profile is suspended; portal access to this assignment is blocked.</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button v-if="permissions.assignmentManage && item.status === 'draft' && item.portfolio" @click="editAssignment(item)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Edit draft</button>
                                <button v-if="permissions.assignmentManage && item.status === 'draft'" @click="submitAssignment(item.uuid)" class="rounded border border-amber-700 px-3 py-1.5 text-xs text-amber-300">Submit for review</button>
                                <button v-if="permissions.assignmentReview && item.status === 'in_review' && item.portfolio" @click="reviewAssignment(item.uuid, 'approve')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Approve</button>
                                <button v-if="permissions.assignmentReview && item.status === 'in_review'" @click="reviewAssignment(item.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject</button>
                                <button v-if="permissions.assignmentManage && item.status === 'active'" @click="revokeAssignment(item.uuid)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Revoke</button>
                            </div>
                        </article>
                        <p v-if="!managementAssignments.length" class="text-sm text-slate-500">No mandate assignments have been created.</p>
                    </div>
                </section>
            </section>
        </div>
    </main>
</template>
