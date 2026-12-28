<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';

type Control = {
    id: number; uuid: string; control_key: string; version: number; name: string; description: string;
    metric_key: string; measurement_unit: string; comparator: string; threshold: string; currency_code: string | null;
    scope_type: string; scope_reference: string | null; effective_from: string; effective_to: string | null;
    status: string; created_by: number; creator?: { name: string }; reviewer?: { name: string } | null;
};
type Observation = {
    uuid: string; observed_value: string; measurement_unit: string; currency_code: string | null;
    scope_type: string; scope_reference: string | null; source_type: string; verification_status: string;
    source_reference: string | null; observed_at: string; notes: string; is_exception: boolean;
    control: { control_key: string; version: number; name: string; metric_key: string; comparator: string; threshold: string };
    recorder?: { name: string }; verification?: { verification_note: string; verified_at: string; verifier?: { name: string } } | null; reviews?: Array<{ status: string; note: string; reviewed_at: string; reviewer?: { name: string } }>; 
};
const props = defineProps<{
    controls: { data: Control[]; links: Array<{ url: string | null; label: string; active: boolean }> };
    observations: { data: Observation[]; links: Array<{ url: string | null; label: string; active: boolean }> };
    permissions: { create: boolean; review: boolean; retire: boolean; recordObservation: boolean; verifyObservation: boolean; reviewObservation: boolean };
}>();

const controlForm = useForm({
    control_key: '', name: '', description: '', metric_key: '', measurement_unit: '',
    comparator: '>', threshold: '', currency_code: '', scope_type: 'platform', scope_reference: '',
    effective_from: '', effective_to: '', supersedes_uuid: '',
    idempotency_key: 'risk-control-' + crypto.randomUUID(),
});
const observationForm = useForm({
    control_uuid: '', observed_value: '', measurement_unit: '', currency_code: '',
    scope_type: 'platform', scope_reference: '', source_type: 'manual', verification_status: 'unverified',
    source_reference: '', observed_at: new Date().toISOString().slice(0, 16), notes: '',
});
function createControl() {
    controlForm.post('/risk/controls', { onSuccess: () => { controlForm.reset('control_key', 'name', 'description', 'metric_key', 'measurement_unit', 'threshold', 'currency_code', 'scope_reference', 'effective_from', 'effective_to', 'supersedes_uuid'); controlForm.idempotency_key = 'risk-control-' + crypto.randomUUID(); } });
}
function submitControl(uuid: string) { router.post('/risk/controls/' + uuid + '/submit', {}); }
function reviewControl(uuid: string, decision: 'approve' | 'reject') {
    const note = window.prompt('Enter the independent review reason (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/risk/controls/' + uuid + '/review', { decision, note });
}
function retireControl(uuid: string) {
    const reason = window.prompt('Enter the retirement reason (minimum 8 characters):');
    if (!reason || reason.trim().length < 8) return;
    router.post('/risk/controls/' + uuid + '/retire', { reason });
}
function changeObservationSource() { observationForm.verification_status = observationForm.source_type === 'estimated' ? 'estimated' : 'unverified'; }
function reviewObservation(uuid: string, decision: 'under_review' | 'resolve' | 'dismiss') { const note = window.prompt('Enter the review note (minimum 8 characters):'); if (!note || note.trim().length < 8) return; router.post('/risk/observations/' + uuid + '/review', { decision, note }); }
function verifyObservation(uuid: string) { const note = window.prompt('Describe the independent verification performed (minimum 8 characters):'); if (!note || note.trim().length < 8) return; router.post('/risk/observations/' + uuid + '/verify', { note }); }
function recordObservation() {
    observationForm.post('/risk/observations', { onSuccess: () => observationForm.reset('observed_value', 'source_reference', 'notes') });
}
function selectControl() {
    const control = props.controls.data.find((item) => item.uuid === observationForm.control_uuid);
    if (!control) return;
    observationForm.measurement_unit = control.measurement_unit;
    observationForm.currency_code = control.currency_code ?? '';
    observationForm.scope_type = control.scope_type;
    observationForm.scope_reference = control.scope_reference ?? '';
}
</script>

<template>
    <Head title="Risk controls & observations" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Phase 2</p>
                <h1 class="mt-2 text-3xl font-semibold">Risk controls & observations</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">A governed register of management-approved controls and source-labelled observations. This workspace is not a live portfolio or trading risk engine.</p>
                <p class="mt-2 text-xs text-amber-300">No default limits or risk appetite are configured. Only approved controls with effective dates can classify observations.</p>
            </header>

            <section v-if="permissions.create" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Create a risk control draft</h2>
                <p class="mt-1 text-xs text-slate-400">Enter a management-approved metric definition and threshold. The creator cannot approve their own control.</p>
                <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="createControl">
                    <label class="text-xs text-slate-400">Control key<input v-model="controlForm.control_key" required maxlength="80" class="field" placeholder="e.g. portfolio.drawdown.max" /></label>
                    <label class="text-xs text-slate-400">Control name<input v-model="controlForm.name" required maxlength="160" class="field" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Description<textarea v-model="controlForm.description" required minlength="8" maxlength="1000" class="field" /></label>
                    <label class="text-xs text-slate-400">Metric key<input v-model="controlForm.metric_key" required maxlength="80" class="field" /></label>
                    <label class="text-xs text-slate-400">Measurement unit<input v-model="controlForm.measurement_unit" required maxlength="32" class="field" placeholder="e.g. percent, USD, contracts" /></label>
                    <label class="text-xs text-slate-400">Comparator<select v-model="controlForm.comparator" class="field"><option value=">">Greater than</option><option value=">=">Greater than or equal</option><option value="<">Less than</option><option value="<=">Less than or equal</option></select></label>
                    <label class="text-xs text-slate-400">Threshold (exact decimal)<input v-model="controlForm.threshold" required inputmode="decimal" class="field" placeholder="e.g. 5.25000000" /></label>
                    <label class="text-xs text-slate-400">Currency (optional)<input v-model="controlForm.currency_code" maxlength="3" class="field" placeholder="USD / NGN / GBP / EUR" /></label>
                    <label class="text-xs text-slate-400">Scope<select v-model="controlForm.scope_type" class="field" @change="controlForm.scope_reference = &quot;&quot;"><option value="platform">Platform</option><option value="trader">Trader</option><option value="portfolio">Portfolio</option></select></label>
                    <label v-if="controlForm.scope_type !== 'platform'" class="text-xs text-slate-400">Scope reference<input v-model="controlForm.scope_reference" required maxlength="120" class="field" /></label>
                    <label class="text-xs text-slate-400">Effective from<input v-model="controlForm.effective_from" required type="date" class="field" /></label>
                    <label class="text-xs text-slate-400">Effective to (optional)<input v-model="controlForm.effective_to" type="date" class="field" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Supersedes (new version only)<select v-model="controlForm.supersedes_uuid" class="field"><option value="">New control</option><option v-for="item in controls.data.filter((c) => ['retired', 'rejected'].includes(c.status))" :key="item.uuid" :value="item.uuid">{{ item.control_key }} · v{{ item.version }} ({{ item.status }})</option></select></label>
                    <div class="md:col-span-2 flex items-center justify-between gap-3">
                        <p v-if="controlForm.errors.control_key || controlForm.errors.threshold" class="text-xs text-rose-300">{{ controlForm.errors.control_key || controlForm.errors.threshold }}</p>
                        <button :disabled="controlForm.processing" class="ml-auto rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">Save draft</button>
                    </div>
                </form>
            </section>

            <section v-if="permissions.recordObservation" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Record an observation</h2>
                <p class="mt-1 text-xs text-slate-400">The source and verification status are mandatory. Manually reported observations cannot be labelled independently verified.</p>
                <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="recordObservation">
                    <label class="text-xs text-slate-400 md:col-span-2">Approved control<select v-model="observationForm.control_uuid" required class="field" @change="selectControl"><option value="">Select a control</option><option v-for="item in controls.data.filter((c) => c.status === 'approved')" :key="item.uuid" :value="item.uuid">{{ item.control_key }} · v{{ item.version }} — {{ item.name }}</option></select></label>
                    <label class="text-xs text-slate-400">Observed value<input v-model="observationForm.observed_value" required inputmode="decimal" class="field" /></label>
                    <label class="text-xs text-slate-400">Measurement unit<input v-model="observationForm.measurement_unit" required maxlength="32" class="field" /></label>
                    <label class="text-xs text-slate-400">Currency<input v-model="observationForm.currency_code" maxlength="3" class="field" /></label>
                    <label class="text-xs text-slate-400">Scope<select v-model="observationForm.scope_type" class="field" @change="observationForm.scope_reference = &quot;&quot;"><option value="platform">Platform</option><option value="trader">Trader</option><option value="portfolio">Portfolio</option></select></label>
                    <label v-if="observationForm.scope_type !== 'platform'" class="text-xs text-slate-400">Scope reference<input v-model="observationForm.scope_reference" required maxlength="120" class="field" /></label>
                    <label class="text-xs text-slate-400">Source type<select v-model="observationForm.source_type" class="field" @change="changeObservationSource"><option value="manual">Manually reported</option><option value="external">External source</option><option value="system">System-derived</option><option value="estimated">Estimated</option></select></label>
                    <label class="text-xs text-slate-400">Verification status<select v-model="observationForm.verification_status" class="field"><option value="unverified">Unverified</option><option value="estimated">Estimated</option></select></label>
                    <label class="text-xs text-slate-400">Observed at<input v-model="observationForm.observed_at" required type="datetime-local" class="field" /></label>
                    <label class="text-xs text-slate-400">Source reference (optional)<input v-model="observationForm.source_reference" maxlength="160" class="field" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2">Notes<textarea v-model="observationForm.notes" required minlength="8" maxlength="1000" class="field" /></label>
                    <div class="md:col-span-2 flex justify-end"><button :disabled="observationForm.processing" class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">Record observation</button></div>
                </form>
            </section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Risk control register</h2>
                <div class="mt-4 space-y-3">
                    <article v-for="item in controls.data" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="font-semibold">{{ item.name }} <span class="text-xs text-slate-400">v{{ item.version }}</span></p><p class="mt-1 text-xs text-slate-400">{{ item.control_key }} · {{ item.metric_key }} · {{ item.measurement_unit }}</p></div>
                            <span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize text-slate-300">{{ item.status.replace('_', ' ') }}</span>
                        </div>
                        <p class="mt-2 text-sm text-slate-300">{{ item.description }}</p>
                        <p class="mt-2 text-xs text-emerald-300">Threshold: {{ item.comparator }} {{ item.threshold }} {{ item.measurement_unit }} · {{ item.currency_code || 'No currency' }} · {{ item.scope_type }} {{ item.scope_reference || '' }}</p>
                        <p class="mt-1 text-xs text-slate-500">Effective {{ item.effective_from }} to {{ item.effective_to || 'open-ended' }} · Maker: {{ item.creator?.name || '—' }} · Reviewer: {{ item.reviewer?.name || '—' }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button v-if="permissions.create && item.status === 'draft'" @click="submitControl(item.uuid)" class="rounded border border-amber-700 px-3 py-1.5 text-xs text-amber-300">Submit for review</button>
                            <button v-if="permissions.review && item.status === 'in_review'" @click="reviewControl(item.uuid, 'approve')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Approve</button>
                            <button v-if="permissions.review && item.status === 'in_review'" @click="reviewControl(item.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject</button>
                            <button v-if="permissions.retire && item.status === 'approved'" @click="retireControl(item.uuid)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Retire</button>
                        </div>
                    </article>
                    <p v-if="!controls.data.length" class="py-8 text-center text-sm text-slate-500">No risk controls have been defined yet. Management must establish and approve policy limits before observations can be assessed.</p>
                </div>
                <nav class="mt-4 flex flex-wrap gap-2"><a v-for="link in controls.links" :key="link.label" :href="link.url || '#'" v-html="link.label" class="rounded border px-3 py-1 text-xs" :class="link.active ? 'border-emerald-500 text-emerald-300' : 'border-slate-700 text-slate-400'" /></nav>
            </section>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Observation history</h2>
                <p class="mt-1 text-xs text-slate-400">Append-only records. Exceptions are evaluated only against the approved control version, measurement unit, scope, currency and effective period.</p>
                <div class="mt-4 space-y-3">
                    <article v-for="item in observations.data" :key="item.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-medium">{{ item.control?.name || 'Risk control' }} · {{ item.control?.control_key }} v{{ item.control?.version }}</p>
                            <span class="rounded-full px-3 py-1 text-xs" :class="item.is_exception ? 'bg-rose-950 text-rose-300' : 'bg-slate-800 text-slate-300'">{{ item.is_exception ? 'Threshold exception' : 'Within configured threshold' }}</span>
                        </div>
                        <p class="mt-2 text-sm text-slate-200">{{ item.observed_value }} {{ item.measurement_unit }} · {{ item.currency_code || 'No currency' }} · {{ item.scope_type }} {{ item.scope_reference || '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">Source: {{ item.source_type }} · Verification: {{ item.verification ? 'independently verified' : item.verification_status }} · {{ item.observed_at }}</p>
                        <p class="mt-2 text-sm text-slate-400">{{ item.notes }}</p>
                        <p class="mt-1 text-xs text-slate-500">Recorded by {{ item.recorder?.name || '—' }} · Ref: {{ item.source_reference || 'Not supplied' }}</p>
                        <p class="mt-2 text-xs text-slate-400">Review status: <span class="capitalize text-slate-200">{{ item.reviews?.[0]?.status || 'open' }}</span></p>
                        <p v-if="item.reviews?.[0]" class="mt-1 text-xs text-slate-500">Reviewed by {{ item.reviews[0].reviewer?.name || '—' }} · {{ item.reviews[0].reviewed_at }} · {{ item.reviews[0].note }}</p>
                        <div v-if="permissions.reviewObservation && (!item.reviews?.length || item.reviews[0].status === 'under_review')" class="mt-3 flex flex-wrap gap-2">
                            <button v-if="!item.reviews?.length" @click="reviewObservation(item.uuid, 'under_review')" class="rounded border border-amber-700 px-3 py-1.5 text-xs text-amber-300">Start review</button>
                            <button v-if="item.reviews?.[0]?.status === 'under_review'" @click="reviewObservation(item.uuid, 'resolve')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Resolve</button>
                            <button v-if="item.reviews?.[0]?.status === 'under_review'" @click="reviewObservation(item.uuid, 'dismiss')" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Dismiss</button>
                        </div>
                        <p v-if="item.verification" class="mt-1 text-xs text-emerald-300">Verified by {{ item.verification.verifier?.name || 'authorised reviewer' }} · {{ item.verification.verified_at }} · {{ item.verification.verification_note }}</p>
                        <button v-if="permissions.verifyObservation && !item.verification && item.source_reference && ['system', 'external'].includes(item.source_type)" @click="verifyObservation(item.uuid)" class="mt-3 rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Verify independently</button>
                    </article>
                    <p v-if="!observations.data.length" class="py-8 text-center text-sm text-slate-500">No observations recorded.</p>
                </div>
                <nav class="mt-4 flex flex-wrap gap-2"><a v-for="link in observations.links" :key="link.label" :href="link.url || '#'" v-html="link.label" class="rounded border px-3 py-1 text-xs" :class="link.active ? 'border-emerald-500 text-emerald-300' : 'border-slate-700 text-slate-400'" /></nav>
            </section>
        </div>
    </main>
</template>

<style scoped>
.field { margin-top: 0.25rem; width: 100%; border: 1px solid rgb(51 65 85); border-radius: 0.25rem; background-color: rgb(2 6 23); padding: 0.5rem; font-size: 0.875rem; line-height: 1.25rem; color: rgb(241 245 249); }
</style>
