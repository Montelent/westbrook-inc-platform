<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Org = { uuid: string; organisation_code: string; legal_name: string };
type Policy = { uuid: string; policy_code: string; title: string; retention_days: number; effective_on: string; status: string; organisation: Org };
type RecordItem = { uuid: string; retention_until: string; legal_hold: boolean; lifecycle_status: string; organisation: Org; evidence: { uuid: string; evidence_type: string; description: string }; policy: { title: string }; events: { event_type: string; note: string; created_at: string; actor?: { name: string } }[] };
defineProps<{ organisations: Org[]; policies: Policy[]; records: RecordItem[]; pendingPolicies: Policy[]; pendingActions: RecordItem[]; canManage: boolean; canReview: boolean }>();
const policy = useForm({ organisation_uuid: '', policy_code: '', title: '', description: '', retention_days: 365, effective_on: new Date().toISOString().slice(0,10) });
const decisions = reactive<Record<string,string>>({});
const notes = reactive<Record<string,string>>({});
const selectedPolicies = reactive<Record<string,string>>({});
const actionValues = reactive<Record<string,string>>({});
function submitPolicy() {
    if (!policy.organisation_uuid) return;
    const org = policy.organisation_uuid;
    policy.transform(({ organisation_uuid, ...data }) => data).post('/investor/organisations/'+org+'/evidence-retention/policies',{preserveScroll:true,onSuccess:()=>policy.reset('policy_code','title','description')});
}
function apply(evidenceUuid:string) {
    const policy_uuid=selectedPolicies[evidenceUuid];
    if(policy_uuid) router.post('/investor/evidence/'+evidenceUuid+'/retention',{policy_uuid},{preserveScroll:true});
}
function request(recordUuid:string) {
    const action=actionValues[recordUuid], note=notes[recordUuid]??'';
    if(action && note.trim().length>=8) router.post('/investor/evidence-retention/'+recordUuid+'/request',{action,note},{preserveScroll:true});
}
function reviewPolicy(item:Policy,decision:'active'|'rejected') {
    const note=notes[item.uuid]??'';
    if(note.trim().length>=8) router.post('/investor/management/evidence-retention/policies/'+item.uuid+'/review',{decision,note},{preserveScroll:true});
}
function reviewAction(item:RecordItem,decision:'approve'|'reject') {
    const note=notes[item.uuid]??'';
    if(note.trim().length>=8) router.post('/investor/management/evidence-retention/'+item.uuid+'/review',{decision,note},{preserveScroll:true});
}
</script>

<template>
<Head title="Evidence retention governance"/>
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8"><div class="mx-auto max-w-6xl space-y-8">
<header><a href="/investor/organisation-evidence" class="text-sm text-cyan-300">← Organisation evidence</a><h1 class="mt-4 text-3xl font-semibold">Evidence retention and records governance</h1><p class="mt-2 max-w-3xl text-sm text-slate-400">Retention schedules, legal holds, archival and disposal authorisations. This governs evidence metadata only; no document files are uploaded, archived or deleted here.</p></header>
<section v-if="canManage" class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Submit retention policy</h2><div class="mt-3 grid gap-3 sm:grid-cols-2"><select v-model="policy.organisation_uuid" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select organisation</option><option v-for="org in organisations" :key="org.uuid" :value="org.uuid">{{org.organisation_code}} — {{org.legal_name}}</option></select><input v-model="policy.policy_code" placeholder="Policy code" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"/><input v-model="policy.title" placeholder="Policy title" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"/><input v-model.number="policy.retention_days" type="number" min="1" max="36500" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"/><label class="text-xs text-slate-400">Effective date<input v-model="policy.effective_on" type="date" class="mt-1 block w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"/></label><input v-model="policy.description" placeholder="Policy rationale (optional)" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"/></div><button @click="submitPolicy" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-sm">Submit for independent review</button></section>
<section class="space-y-3"><h2 class="text-xl font-semibold">Retention policies</h2><article v-for="p in policies" :key="p.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-cyan-300">{{p.organisation.organisation_code}} · {{p.policy_code}}</p><h3 class="font-semibold">{{p.title}}</h3><p class="text-xs text-slate-400">{{p.retention_days}} days · effective {{p.effective_on}} · {{p.status}}</p></article></section>
<section class="space-y-3"><h2 class="text-xl font-semibold">Retention records</h2><article v-for="r in records" :key="r.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-cyan-300">{{r.organisation.organisation_code}} · {{r.evidence.evidence_type}}</p><h3 class="font-semibold">{{r.evidence.description}}</h3><p class="text-xs text-slate-400">{{r.policy.title}} · retain until {{r.retention_until}}</p><p class="mt-1 text-xs">State: {{r.lifecycle_status}} · Legal hold: {{r.legal_hold?'Yes':'No'}}</p><div v-if="canManage && r.lifecycle_status==='retained'" class="mt-3 grid gap-2 sm:grid-cols-3"><select v-model="selectedPolicies[r.evidence.uuid]" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="">Apply another policy (if none yet)</option><option v-for="p in policies.filter(x=>x.organisation.uuid===r.organisation.uuid && x.status==='active')" :key="p.uuid" :value="p.uuid">{{p.policy_code}} — {{p.title}}</option></select><select v-model="actionValues[r.uuid]" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"><option value="">Lifecycle action</option><option value="archive">Request archive</option><option value="dispose">Request disposal authorisation</option><option value="place_hold">Request legal hold</option><option v-if="r.legal_hold" value="release_hold">Request hold release</option></select><input v-model="notes[r.uuid]" placeholder="Reason (8+ characters)" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"/><button @click="request(r.uuid)" class="rounded bg-indigo-700 px-3 py-2 text-xs">Submit action</button></div><div class="mt-3 border-t border-slate-800 pt-2"><p class="text-xs font-semibold">Lifecycle history</p><p v-for="e in r.events" :key="e.created_at+e.event_type" class="mt-1 text-xs text-slate-500">{{e.created_at}} · {{e.event_type}} · {{e.actor?.name}} — {{e.note}}</p></div></article><p v-if="!records.length" class="text-sm text-slate-500">No retention records yet. Apply an approved policy to accepted evidence metadata.</p></section>
<section v-if="canReview" class="space-y-4"><h2 class="text-xl font-semibold">Independent review queue</h2><article v-for="p in pendingPolicies" :key="p.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-4"><p class="text-xs text-amber-300">Policy · {{p.organisation.organisation_code}} · {{p.policy_code}}</p><h3 class="font-semibold">{{p.title}}</h3><textarea v-model="notes[p.uuid]" placeholder="Review rationale (8+ characters)" class="mt-2 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"/><div class="mt-2 flex gap-2"><button @click="reviewPolicy(p,'active')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Approve</button><button @click="reviewPolicy(p,'rejected')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject</button></div></article><article v-for="r in pendingActions" :key="r.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-4"><p class="text-xs text-amber-300">{{r.organisation.organisation_code}} · {{r.evidence.description}} · {{r.lifecycle_status}}</p><textarea v-model="notes[r.uuid]" placeholder="Independent decision rationale (8+ characters)" class="mt-2 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"/><div class="mt-2 flex gap-2"><button @click="reviewAction(r,'approve')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Approve</button><button @click="reviewAction(r,'reject')" class="rounded bg-rose-800 px-3 py-2 text-xs">Reject</button></div></article></section>
</div></main>
</template>
