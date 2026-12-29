<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type UserSummary={id:number;name:string};
type Currency={code:string;name:string};
type RiskLimit={
    id:number;uuid:string;metric_key:string;scope_type:string;scope_reference:string|null;
    threshold_value:string;unit:string;currency_code:string|null;effective_from:string;
    effective_to:string|null;rationale:string;policy_reference:string|null;status:string;
    revision_of_id:number|null;created_by:number;creator:UserSummary|null;reviewed_by:number|null;
    reviewer:UserSummary|null;review_note:string|null;
};
type Observation={
    id:number;uuid:string;metric_key:string;scope_type:string;scope_reference:string|null;
    observed_value:string|null;unit:string|null;currency_code:string|null;observed_at:string;
    severity_label:string;source_type:string;source_reference:string|null;description:string;
    status:string;resolution_note:string|null;created_by:number;creator:UserSummary|null;
    resolved_by:number|null;resolver:UserSummary|null;
};
const props=defineProps<{
    riskLimits:RiskLimit[];
    observations:Observation[];
    currencies:Currency[];
    abilities:{manageLimits:boolean;reviewLimits:boolean;createObservations:boolean;reviewObservations:boolean};
    dataNotice:string;
    currentUserId:number;
}>();

const scopes=['platform','portfolio','trader','investor','asset','strategy'];
function localDateTime(){return new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,16);}
const limitForm=reactive({
    metric_key:'',scope_type:'platform',scope_reference:'',threshold_value:'',unit:'',
    currency_code:'',effective_from:'',effective_to:'',rationale:'',policy_reference:'',revision_of_id:'',
});
const observationForm=reactive({
    metric_key:'',scope_type:'platform',scope_reference:'',observed_value:'',unit:'',
    currency_code:'',observed_at:localDateTime(),severity_label:'',
    source_reference:'',description:'',
});
const reviewTarget=ref<RiskLimit|null>(null);
const reviewForm=reactive({decision:'approve',note:''});
const retireTarget=ref<RiskLimit|null>(null);
const retireForm=reactive({reason:''});
const observationTarget=ref<Observation|null>(null);
const observationReview=reactive({decision:'under_review',note:''});
const approvedCount=computed(()=>props.riskLimits.filter(x=>x.status==='approved').length);
const pendingCount=computed(()=>props.riskLimits.filter(x=>x.status==='in_review').length);
const openObservations=computed(()=>props.observations.filter(x=>['open','under_review'].includes(x.status)).length);

function createLimit(){router.post('/risk/limits',{...limitForm,scope_reference:limitForm.scope_type==='platform'?'':limitForm.scope_reference||undefined,currency_code:limitForm.currency_code||undefined,effective_to:limitForm.effective_to||undefined,revision_of_id:limitForm.revision_of_id||undefined},{preserveScroll:true,onSuccess:()=>{Object.assign(limitForm,{metric_key:'',scope_type:'platform',scope_reference:'',threshold_value:'',unit:'',currency_code:'',effective_from:'',effective_to:'',rationale:'',policy_reference:'',revision_of_id:''});}});}
function createObservation(){router.post('/risk/observations',{...observationForm,scope_reference:observationForm.scope_type==='platform'?'':observationForm.scope_reference||undefined,observed_value:observationForm.observed_value||undefined,unit:observationForm.unit||undefined,currency_code:observationForm.currency_code||undefined,source_reference:observationForm.source_reference||undefined},{preserveScroll:true,onSuccess:()=>{Object.assign(observationForm,{metric_key:'',scope_type:'platform',scope_reference:'',observed_value:'',unit:'',currency_code:'',observed_at:localDateTime(),severity_label:'',source_reference:'',description:''});}});}
function submitLimit(limit:RiskLimit){router.post('/risk/limits/'+limit.uuid+'/submit',{}, {preserveScroll:true});}
function openReview(limit:RiskLimit,decision:string){reviewTarget.value=limit;reviewForm.decision=decision;reviewForm.note='';}
function saveReview(){if(!reviewTarget.value)return;router.post('/risk/limits/'+reviewTarget.value.uuid+'/review',reviewForm,{preserveScroll:true,onSuccess:()=>reviewTarget.value=null});}
function startRevision(limit:RiskLimit){Object.assign(limitForm,{metric_key:limit.metric_key,scope_type:limit.scope_type,scope_reference:limit.scope_reference??'',threshold_value:limit.threshold_value,unit:limit.unit,currency_code:limit.currency_code??'',effective_from:limit.effective_from.slice(0,10),effective_to:limit.effective_to?.slice(0,10)??'',rationale:limit.rationale,policy_reference:limit.policy_reference??'',revision_of_id:String(limit.id)});window.scrollTo({top:0,behavior:'smooth'});}
function saveRetirement(){if(!retireTarget.value)return;router.post('/risk/limits/'+retireTarget.value.uuid+'/retire',retireForm,{preserveScroll:true,onSuccess:()=>retireTarget.value=null});}
function openObservationReview(item:Observation,decision:string){observationTarget.value=item;observationReview.decision=decision;observationReview.note='';}
function saveObservationReview(){if(!observationTarget.value)return;router.post('/risk/observations/'+observationTarget.value.uuid+'/review',observationReview,{preserveScroll:true,onSuccess:()=>observationTarget.value=null});}
function displayValue(value:string|null,unit:string|null,currency:string|null){if(value===null)return 'Not supplied';return [value,unit,currency].filter(Boolean).join(' ');}
</script>

<template>
<Head title="Risk management centre" />
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
<div class="mx-auto max-w-7xl">
<header class="flex flex-wrap items-center justify-between gap-4">
<div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / RISK</p><h1 class="mt-2 text-3xl font-semibold">Risk management centre</h1>
                    <a href="/notifications" class="mt-3 inline-flex text-xs text-emerald-300 hover:underline">Open notifications →</a><p class="mt-2 text-sm text-slate-400">Governed risk limits and manually recorded observations.</p></div>
<a href="/management" class="text-sm text-amber-300">Back to management</a>
</header>
<div class="mt-6 rounded-lg border border-amber-800/60 bg-amber-950/30 p-4 text-sm text-amber-100">{{dataNotice}}</div>
<div class="mt-6 grid gap-4 sm:grid-cols-3">
<div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-400">Approved policy limits</p><p class="mt-2 text-3xl font-semibold">{{approvedCount}}</p></div>
<div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-400">Awaiting independent review</p><p class="mt-2 text-3xl font-semibold">{{pendingCount}}</p></div>
<div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-400">Open manual observations</p><p class="mt-2 text-3xl font-semibold">{{openObservations}}</p></div>
</div>

<section v-if="abilities.manageLimits" class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">{{limitForm.revision_of_id?'Prepare risk limit revision':'Create risk limit draft'}}</h2>
<p class="mt-1 text-xs text-slate-400">Thresholds, metric definitions, units and scope are supplied by authorised management. Creating a draft does not activate a limit.</p>
<form class="mt-4 grid gap-3 md:grid-cols-3" @submit.prevent="createLimit">
<label class="text-xs text-slate-400">Metric key<input v-model="limitForm.metric_key" required maxlength="100" placeholder="e.g. portfolio.drawdown" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Scope<select v-model="limitForm.scope_type" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option v-for="scope in scopes" :key="scope" :value="scope">{{scope}}</option></select></label>
<label v-if="limitForm.scope_type!=='platform'" class="text-xs text-slate-400">Scope reference<input v-model="limitForm.scope_reference" required maxlength="120" placeholder="Authorised portfolio/trader reference" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Threshold value<input v-model="limitForm.threshold_value" required type="number" step="any" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Unit<input v-model="limitForm.unit" required maxlength="32" placeholder="Management-defined unit" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Currency (if applicable)<select v-model="limitForm.currency_code" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option value="">Not currency-denominated</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{currency.code}} · {{currency.name}}</option></select></label>
<label class="text-xs text-slate-400">Effective from<input v-model="limitForm.effective_from" type="date" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Effective to (optional)<input v-model="limitForm.effective_to" type="date" :min="limitForm.effective_from||undefined" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Policy reference (optional)<input v-model="limitForm.policy_reference" maxlength="255" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400 md:col-span-3">Rationale<textarea v-model="limitForm.rationale" required minlength="8" maxlength="1000" rows="2" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></textarea></label>
<div class="md:col-span-3 flex flex-wrap items-center gap-3"><button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Save draft</button><span v-if="limitForm.revision_of_id" class="text-xs text-slate-400">Revision of risk limit #{{limitForm.revision_of_id}}</span></div>
</form>
</section>

<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Risk limit register</h2>
<p class="mt-1 text-xs text-slate-400">Approved limits are immutable. Changes require a new revision and independent approval.</p>
<div class="mt-4 space-y-3">
<article v-for="limit in riskLimits" :key="limit.uuid" class="rounded-lg border border-slate-800 p-4">
<div class="flex flex-wrap items-start justify-between gap-3"><div><div class="flex flex-wrap items-center gap-2"><strong>{{limit.metric_key}}</strong><span class="rounded bg-slate-800 px-2 py-1 text-xs">{{limit.status}}</span><span v-if="limit.revision_of_id" class="text-xs text-slate-400">Revision</span></div><p class="mt-1 text-sm text-slate-300">{{limit.threshold_value}} {{limit.unit}} <span v-if="limit.currency_code">{{limit.currency_code}}</span> · {{limit.scope_type}}<span v-if="limit.scope_reference"> / {{limit.scope_reference}}</span></p><p class="mt-1 text-xs text-slate-400">Effective {{limit.effective_from}}<span v-if="limit.effective_to"> to {{limit.effective_to}}</span> · Created by {{limit.creator?.name??'Staff'}}<span v-if="limit.reviewer"> · Reviewed by {{limit.reviewer.name}}</span></p><p class="mt-2 text-sm text-slate-400">{{limit.rationale}}</p><p v-if="limit.review_note" class="mt-1 text-xs text-slate-500">Review note: {{limit.review_note}}</p></div>
<div class="flex flex-wrap gap-2">
<button v-if="abilities.manageLimits && limit.status==='draft' && limit.created_by===props.currentUserId" @click="submitLimit(limit)" class="rounded border border-amber-700 px-3 py-2 text-xs text-amber-300">Submit</button>
<button v-if="abilities.reviewLimits && limit.status==='in_review' && limit.created_by!==props.currentUserId" @click="openReview(limit,'approve')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Review</button>
<button v-if="abilities.manageLimits && ['approved','rejected'].includes(limit.status) && !riskLimits.some(x=>x.revision_of_id===limit.id)" @click="startRevision(limit)" class="rounded border border-slate-600 px-3 py-2 text-xs">Prepare revision</button>
<button v-if="abilities.manageLimits && limit.status==='approved' && limit.created_by!==props.currentUserId" @click="retireTarget=limit;retireForm.reason=''" class="rounded border border-rose-800 px-3 py-2 text-xs text-rose-300">Retire</button>
</div></div>
</article>
<p v-if="!riskLimits.length" class="text-sm text-slate-500">No risk limits have been recorded.</p>
</div>
</section>

<section v-if="abilities.createObservations" class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Record manual risk observation</h2>
<p class="mt-1 text-xs text-slate-400">This form records staff observations only. It does not generate automated or live risk alerts.</p>
<form class="mt-4 grid gap-3 md:grid-cols-3" @submit.prevent="createObservation">
<label class="text-xs text-slate-400">Metric key<input v-model="observationForm.metric_key" required maxlength="100" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Scope<select v-model="observationForm.scope_type" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option v-for="scope in scopes" :key="scope" :value="scope">{{scope}}</option></select></label>
<label v-if="observationForm.scope_type!=='platform'" class="text-xs text-slate-400">Scope reference<input v-model="observationForm.scope_reference" required maxlength="120" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Observed value (optional)<input v-model="observationForm.observed_value" type="number" step="any" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Unit (optional)<input v-model="observationForm.unit" maxlength="32" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Currency (optional)<select v-model="observationForm.currency_code" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option value="">Not currency-denominated</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{currency.code}}</option></select></label>
<label class="text-xs text-slate-400">Observed at<input v-model="observationForm.observed_at" type="datetime-local" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Severity label (staff supplied)<input v-model="observationForm.severity_label" required maxlength="32" placeholder="Use approved internal terminology" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Source reference (optional)<input v-model="observationForm.source_reference" maxlength="255" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400 md:col-span-3">Observation details<textarea v-model="observationForm.description" required minlength="8" maxlength="5000" rows="3" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></textarea></label>
<div class="md:col-span-3"><button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Record observation</button></div>
</form>
</section>

<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Manual risk observation register</h2>
<div class="mt-4 space-y-3">
<article v-for="item in observations" :key="item.uuid" class="rounded-lg border border-slate-800 p-4">
<div class="flex flex-wrap items-start justify-between gap-3"><div><div class="flex flex-wrap items-center gap-2"><strong>{{item.metric_key}}</strong><span class="rounded bg-slate-800 px-2 py-1 text-xs">{{item.status}}</span><span class="rounded border border-slate-700 px-2 py-1 text-xs">{{item.source_type}}</span><span class="text-xs text-slate-400">Staff severity: {{item.severity_label}}</span></div><p class="mt-1 text-sm text-slate-300">{{displayValue(item.observed_value,item.unit,item.currency_code)}} · {{item.scope_type}}<span v-if="item.scope_reference"> / {{item.scope_reference}}</span></p><p class="mt-1 text-xs text-slate-400">Observed {{item.observed_at}} · Recorded by {{item.creator?.name??'Staff'}}</p><p class="mt-2 whitespace-pre-wrap text-sm text-slate-300">{{item.description}}</p><p v-if="item.resolution_note" class="mt-2 text-xs text-slate-500">Review note: {{item.resolution_note}}</p></div>
<div v-if="abilities.reviewObservations && ['open','under_review'].includes(item.status) && item.created_by!==props.currentUserId" class="flex flex-wrap gap-2"><button v-if="item.status==='open'" @click="openObservationReview(item,'under_review')" class="rounded border border-amber-700 px-3 py-2 text-xs text-amber-300">Review</button><button v-if="item.status==='under_review'" @click="openObservationReview(item,'resolve')" class="rounded border border-emerald-700 px-3 py-2 text-xs text-emerald-300">Resolve</button><button v-if="item.status==='under_review'" @click="openObservationReview(item,'dismiss')" class="rounded border border-slate-600 px-3 py-2 text-xs">Dismiss</button></div>
</div>
</article>
<p v-if="!observations.length" class="text-sm text-slate-500">No manual risk observations have been recorded.</p>
</div>
</section>

<div v-if="reviewTarget" class="fixed inset-0 z-50 grid place-items-center bg-black/70 p-4"><div class="w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Review risk limit</h2><p class="mt-1 text-sm text-slate-400">{{reviewTarget.metric_key}}</p><label class="mt-4 block text-xs text-slate-400">Decision<select v-model="reviewForm.decision" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="approve">Approve</option><option value="reject">Reject</option></select></label><label class="mt-3 block text-xs text-slate-400">Review note<textarea v-model="reviewForm.note" required minlength="8" maxlength="500" rows="3" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea></label><div class="mt-4 flex justify-end gap-2"><button @click="reviewTarget=null" class="rounded border border-slate-700 px-3 py-2 text-sm">Cancel</button><button @click="saveReview" class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Submit review</button></div></div></div>
<div v-if="retireTarget" class="fixed inset-0 z-50 grid place-items-center bg-black/70 p-4"><div class="w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Retire approved risk limit</h2><p class="mt-1 text-sm text-slate-400">{{retireTarget.metric_key}} · {{retireTarget.threshold_value}} {{retireTarget.unit}}</p><label class="mt-4 block text-xs text-slate-400">Reason<textarea v-model="retireForm.reason" required minlength="8" maxlength="500" rows="3" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea></label><div class="mt-4 flex justify-end gap-2"><button @click="retireTarget=null" class="rounded border border-slate-700 px-3 py-2 text-sm">Cancel</button><button @click="saveRetirement" class="rounded bg-rose-700 px-4 py-2 text-sm">Retire limit</button></div></div></div>
<div v-if="observationTarget" class="fixed inset-0 z-50 grid place-items-center bg-black/70 p-4"><div class="w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Review manual observation</h2><p class="mt-1 text-sm text-slate-400">{{observationTarget.metric_key}}</p><label class="mt-4 block text-xs text-slate-400">Decision<select v-model="observationReview.decision" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option v-if="observationTarget.status==='open'" value="under_review">Move to under review</option><option v-if="observationTarget.status==='under_review'" value="resolve">Resolve</option><option v-if="observationTarget.status==='under_review'" value="dismiss">Dismiss</option></select></label><label class="mt-3 block text-xs text-slate-400">Review note<textarea v-model="observationReview.note" required minlength="8" maxlength="1000" rows="3" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"></textarea></label><div class="mt-4 flex justify-end gap-2"><button @click="observationTarget=null" class="rounded border border-slate-700 px-3 py-2 text-sm">Cancel</button><button @click="saveObservationReview" class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Save review</button></div></div></div>
</div>
</main>
</template>
