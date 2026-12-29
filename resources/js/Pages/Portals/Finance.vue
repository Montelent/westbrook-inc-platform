<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';

type Account = { id:number; code:string; name:string; account_type:string; normal_balance:string; currency_policy:string; currency_code:string|null; status:string; is_control:boolean; is_system:boolean; lines_count:number; parent?:{code:string;name:string}|null };
type Period = { id:number; label:string; starts_on:string; ends_on:string; status:string; draft_entries_count:number };
type Evidence = { id:number; uuid:string; original_filename:string; file_size:number; created_at:string };
type CompanyItem = { id:number; uuid:string; item_type:string; category:string; description:string; effective_date:string; period_id:number; currency_code:string; amount:string; status:string; created_by:number; primary_account_id:number; counter_account_id:number; source_reference:string|null; revision_of_id:number|null; revisionOf?:{uuid:string}|null; revision?:{uuid:string}|null; creator?:{name:string}|null; reviewed_by:number|null; reviewer?:{name:string}|null; review_note:string|null; cancellation_reason:string|null; cancelled_at:string|null; cancelled_by:number|null; journal?:{uuid:string;status:string;entry_number:string}|null; primary_account:{code:string;name:string}; counter_account:{code:string;name:string}; evidence:Evidence[] };
type Journal = { id:number; uuid:string; entry_number:string; description:string; effective_date:string; status:string; approval_status:string; created_by:number|null; creator?:{name:string}|null; approved_by:number|null; approval_note:string|null; lines:Array<{id:number;debit:string;credit:string;currency_code:string;account:{code:string;name:string}}> };
const { accounts, periods, journals, currencies, companyItems, companyItemReport, summary, abilities, currentUserId } = defineProps<{
 accounts:Account[]; periods:Period[]; journals:Journal[]; companyItems:CompanyItem[]; companyItemReport:Array<{item_type:string;currency_code:string;period_id:number;period_label:string;status:string;item_count:number|string;total_amount:string}>; currencies:Array<{code:string;name:string}>;
 summary:{accounts:number;open_periods:number;pending_approvals:number;posted_journals:number};
 abilities:{manageAccounts:boolean;managePeriods:boolean;draftJournals:boolean;reviewJournals:boolean;postJournals:boolean;readCompanyItems:boolean;createCompanyItems:boolean;submitCompanyItems:boolean;reviewCompanyItems:boolean;postCompanyItems:boolean;uploadCompanyEvidence:boolean;readCompanyEvidence:boolean;cancelCompanyItems:boolean}; currentUserId:number;
}>();
const accountForm=useForm({code:'',name:'',account_type:'asset',normal_balance:'debit',currency_policy:'multi',currency_code:'',parent_id:'',is_control:false});
const periodForm=useForm({label:'',starts_on:'',ends_on:''});
const reviewNotes=useForm({decision:'approve',note:''});
const companyItemForm=useForm({item_type:'revenue',category:'',description:'',effective_date:new Date().toISOString().slice(0,10),period_id:'',currency_code:'',amount:'',primary_account_id:'',counter_account_id:'',source_reference:'',revision_of_uuid:'',idempotency_key:crypto.randomUUID()});
const companyReviewForm=useForm({decision:'approve',note:''});
const evidenceForm=useForm({evidence:null as File|null});
function createCompanyItem(){companyItemForm.post('/finance/company-items',{preserveScroll:true,onSuccess:()=>{companyItemForm.reset();companyItemForm.idempotency_key=crypto.randomUUID();}});}
function prepareCompanyRevision(item:CompanyItem){Object.assign(companyItemForm,{item_type:item.item_type,category:item.category,description:item.description,effective_date:item.effective_date.slice(0,10),period_id:String(item.period_id),currency_code:item.currency_code,amount:item.amount,primary_account_id:String(item.primary_account_id),counter_account_id:String(item.counter_account_id),source_reference:item.source_reference??'',revision_of_uuid:item.uuid,idempotency_key:crypto.randomUUID()});window.scrollTo({top:0,behavior:'smooth'});}
function submitCompanyItem(uuid:string){router.post('/finance/company-items/'+uuid+'/submit',{}, {preserveScroll:true});}
function reviewCompanyItem(uuid:string){router.post('/finance/company-items/'+uuid+'/review',companyReviewForm.data(),{preserveScroll:true,onSuccess:()=>companyReviewForm.reset()});}
function createCompanyJournal(uuid:string){router.post('/finance/company-items/'+uuid+'/journal',{}, {preserveScroll:true});}
function markCompanyItemPosted(uuid:string){router.post('/finance/company-items/'+uuid+'/posted',{}, {preserveScroll:true});}
function cancelCompanyItem(uuid:string){const reason=window.prompt('Why is this unposted item being cancelled? (At least 8 characters)');if(reason!==null && reason.trim().length>=8)router.post('/finance/company-items/'+uuid+'/cancel',{reason:reason.trim()},{preserveScroll:true});}
function selectEvidenceFile(event:Event){const input=event.target as HTMLInputElement;evidenceForm.evidence=input.files?.[0]??null;}
function uploadCompanyEvidence(uuid:string){evidenceForm.post('/finance/company-items/'+uuid+'/evidence',{forceFormData:true,preserveScroll:true,onSuccess:()=>evidenceForm.reset()});}
function createAccount(){accountForm.post('/finance/accounts',{preserveScroll:true,onSuccess:()=>accountForm.reset()});}
function createPeriod(){periodForm.post('/finance/periods',{preserveScroll:true,onSuccess:()=>periodForm.reset()});}
function closePeriod(id:number){if(confirm('Close this accounting period? It cannot be reopened from this screen.'))router.post('/finance/periods/'+id+'/close',{}, {preserveScroll:true});}
function submitJournal(uuid:string){router.post('/finance/journals/'+uuid+'/submit',{}, {preserveScroll:true});}
function reviewJournal(uuid:string){reviewNotes.post('/finance/journals/'+uuid+'/review',{preserveScroll:true,onSuccess:()=>reviewNotes.reset()});}
function postJournal(uuid:string){if(confirm('Post this independently approved journal? Posted entries are immutable.'))router.post('/finance/journals/'+uuid+'/post',{}, {preserveScroll:true});}
function changeAccountStatus(account:Account){router.patch('/finance/accounts/'+account.id+'/status',{status:account.status==='active'?'inactive':'active'},{preserveScroll:true});}
</script>

<template>
<Head title="Finance control centre" />
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
<section class="mx-auto max-w-7xl">
<header class="flex flex-wrap items-center justify-between gap-4">
<div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / CONTROL CENTRE</p><h1 class="mt-2 text-3xl font-semibold">Finance control centre</h1><p class="mt-2 text-sm text-slate-400">Chart of accounts, accounting periods and independently reviewed journals.</p></div>
<div class="flex gap-4"><a href="/finance/reports" class="text-sm text-amber-300">Financial analytics</a><a href="/finance/treasury" class="text-sm text-amber-300">Treasury</a><a href="/finance/currency-rates" class="text-sm text-amber-300">FX reference rates</a><a href="/dashboard" class="text-sm text-amber-300">Back to dashboard</a></div>
</header>
<div class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<article v-for="item in [{label:'Active accounts',value:summary.accounts},{label:'Open periods',value:summary.open_periods},{label:'Pending approvals',value:summary.pending_approvals},{label:'Posted journals',value:summary.posted_journals}]" :key="item.label" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-sm text-slate-400">{{item.label}}</p><p class="mt-2 text-2xl font-semibold">{{item.value}}</p></article>
</div>

<section v-if="abilities.manageAccounts" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Create ledger account</h2>
<form @submit.prevent="createAccount" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<input v-model="accountForm.code" required maxlength="32" placeholder="Account code" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="accountForm.name" required maxlength="160" placeholder="Account name" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<select v-model="accountForm.account_type" class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="asset">Asset</option><option value="liability">Liability</option><option value="equity">Equity</option><option value="income">Income</option><option value="expense">Expense</option></select>
<select v-model="accountForm.normal_balance" class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="debit">Debit normal</option><option value="credit">Credit normal</option></select>
<select v-model="accountForm.currency_policy" class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="multi">Multi-currency</option><option value="single">Single currency</option></select>
<select v-if="accountForm.currency_policy==='single'" v-model="accountForm.currency_code" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Choose currency</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{currency.code}} · {{currency.name}}</option></select>
<select v-model="accountForm.parent_id" class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">No parent account</option><option v-for="account in accounts" :key="account.id" :value="String(account.id)">{{account.code}} · {{account.name}}</option></select>
<label class="flex items-center gap-2 text-sm"><input v-model="accountForm.is_control" type="checkbox">Control account (subledger only)</label>
<button :disabled="accountForm.processing" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950 sm:col-span-2 lg:col-span-4">Create account</button>
<p v-for="(error,key) in accountForm.errors" :key="key" class="text-sm text-rose-300 lg:col-span-4">{{error}}</p>
</form>
</section>

<section v-if="abilities.managePeriods" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Open accounting period</h2>
<form @submit.prevent="createPeriod" class="mt-4 grid gap-3 sm:grid-cols-3">
<input v-model="periodForm.label" required maxlength="80" placeholder="Period label (e.g. FY2027-Q1)" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="periodForm.starts_on" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="periodForm.ends_on" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<button :disabled="periodForm.processing" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950 sm:col-span-3">Open period</button>
<p v-for="(error,key) in periodForm.errors" :key="key" class="text-sm text-rose-300 sm:col-span-3">{{error}}</p>
</form>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Chart of accounts</h2>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Code</th><th class="p-2">Account</th><th class="p-2">Class</th><th class="p-2">Currency</th><th class="p-2">Activity</th><th class="p-2">Status</th><th class="p-2"></th></tr></thead><tbody><tr v-for="account in accounts" :key="account.id" class="border-t border-slate-800"><td class="p-2 font-mono">{{account.code}}</td><td class="p-2">{{account.name}}<span v-if="account.is_control" class="ml-2 text-xs text-amber-300">Control</span></td><td class="p-2 capitalize">{{account.account_type}}</td><td class="p-2">{{account.currency_policy==='single'?account.currency_code:'Multi'}}</td><td class="p-2">{{account.lines_count}} lines</td><td class="p-2">{{account.status}}</td><td class="p-2"><button v-if="abilities.manageAccounts && !account.is_system" @click="changeAccountStatus(account)" class="text-amber-300">{{account.status==='active'?'Deactivate':'Activate'}}</button></td></tr><tr v-if="!accounts.length"><td colspan="7" class="p-4 text-slate-500">No accounts configured. Add accounts only after accounting review.</td></tr></tbody></table></div>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Accounting periods</h2>
<div class="mt-4 space-y-2"><article v-for="period in periods" :key="period.id" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-800 p-3"><div><strong>{{period.label}}</strong><p class="text-sm text-slate-400">{{period.starts_on}} – {{period.ends_on}} · {{period.draft_entries_count}} unresolved drafts</p></div><div class="flex items-center gap-3"><span class="text-xs uppercase text-amber-300">{{period.status}}</span><button v-if="abilities.managePeriods && period.status==='open'" @click="closePeriod(period.id)" class="text-sm text-rose-300">Close period</button></div></article><p v-if="!periods.length" class="text-sm text-slate-500">No accounting periods configured.</p></div>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Journal register</h2>
<div class="mt-4 space-y-3"><article v-for="journal in journals" :key="journal.id" class="rounded-lg border border-slate-800 p-4"><div class="flex flex-wrap justify-between gap-2"><div><strong>{{journal.entry_number}} · {{journal.description}}</strong><p class="text-xs text-slate-500">{{journal.effective_date}} · Maker: {{journal.creator?.name??'Unavailable'}}</p></div><div class="flex gap-2 text-xs uppercase"><span class="text-slate-300">{{journal.status}}</span><span class="text-amber-300">{{journal.approval_status.replaceAll('_',' ')}}</span></div></div><div class="mt-3 grid gap-1 text-xs text-slate-400"><p v-for="line in journal.lines" :key="line.id">{{line.account.code}} {{line.account.name}} · {{line.currency_code}} · Dr {{line.debit}} / Cr {{line.credit}}</p></div><p v-if="journal.approval_note" class="mt-2 text-xs text-slate-500">Review: {{journal.approval_note}}</p><div class="mt-3 flex flex-wrap gap-3"><button v-if="abilities.draftJournals && journal.status==='draft' && journal.approval_status==='not_required'" @click="submitJournal(journal.uuid)" class="text-sm text-amber-300">Submit for review</button><form v-if="abilities.reviewJournals && journal.status==='draft' && journal.approval_status==='pending' && journal.created_by!==null && journal.created_by!==currentUserId" @submit.prevent="reviewJournal(journal.uuid)" class="flex flex-wrap gap-2"><select v-model="reviewNotes.decision" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="approve">Approve</option><option value="reject">Reject</option></select><input v-model="reviewNotes.note" required minlength="8" maxlength="500" placeholder="Independent review rationale" class="min-w-52 rounded border border-slate-700 bg-slate-950 p-2 text-sm"><button class="rounded bg-amber-400 px-3 py-2 text-sm font-semibold text-slate-950">Record review</button></form><button v-if="abilities.postJournals && journal.status==='draft' && journal.approval_status==='approved'" @click="postJournal(journal.uuid)" class="text-sm text-emerald-300">Post approved journal</button></div></article><p v-if="!journals.length" class="text-sm text-slate-500">No journal entries yet.</p></div>
</section>
<section v-if="abilities.readCompanyItems" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Company revenue and expenses</h2>
<p class="mt-1 text-sm text-slate-400">Company entitlements and operating costs only. Investor principal, client assets and portfolio gains must never be entered here.</p>
<form v-if="abilities.createCompanyItems" @submit.prevent="createCompanyItem" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
<select v-model="companyItemForm.item_type" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="revenue">Company revenue</option><option value="expense">Company expense</option></select>
<input v-model="companyItemForm.category" required maxlength="80" placeholder="Category (policy-defined)" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="companyItemForm.description" required maxlength="500" placeholder="Description / contractual basis" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="companyItemForm.effective_date" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<select v-model="companyItemForm.period_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Choose open period</option><option v-for="period in periods.filter(p=>p.status==='open')" :key="period.id" :value="String(period.id)">{{period.label}}</option></select>
<select v-model="companyItemForm.currency_code" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Choose currency</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{currency.code}} · {{currency.name}}</option></select>
<input v-model="companyItemForm.amount" required inputmode="decimal" placeholder="Exact amount (up to 8 decimals)" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<select v-model="companyItemForm.primary_account_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Income / expense account</option><option v-for="account in accounts.filter(a=>a.status==='active' && !a.is_control)" :key="account.id" :value="String(account.id)">{{account.code}} · {{account.name}} ({{account.account_type}})</option></select>
<select v-model="companyItemForm.counter_account_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Receivable / payable account</option><option v-for="account in accounts.filter(a=>a.status==='active' && !a.is_control)" :key="account.id" :value="String(account.id)">{{account.code}} · {{account.name}} ({{account.account_type}})</option></select>
<input v-model="companyItemForm.source_reference" maxlength="120" placeholder="Agreement / invoice reference" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="companyItemForm.revision_of_uuid" readonly placeholder="Revision source (optional)" class="rounded-lg border border-slate-700 bg-slate-950 p-3 text-slate-400">

<button :disabled="companyItemForm.processing" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Save company item draft</button>
<p v-for="(error,key) in companyItemForm.errors" :key="key" class="text-sm text-rose-300 lg:col-span-3">{{error}}</p>
</form>
<section v-if="abilities.readCompanyItems" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Revenue and expense register summary</h2>
<p class="mt-1 text-sm text-slate-400">Read-only source-record totals grouped by type, currency, accounting period and workflow status. Amounts are never combined across currencies. This is not a ledger balance, trial balance or financial statement.</p>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Period</th><th class="p-2">Type</th><th class="p-2">Currency</th><th class="p-2">Status</th><th class="p-2">Items</th><th class="p-2">Source total</th></tr></thead><tbody><tr v-for="(row,index) in companyItemReport" :key="index" class="border-t border-slate-800"><td class="p-2">{{row.period_label}}</td><td class="p-2 capitalize">{{row.item_type}}</td><td class="p-2">{{row.currency_code}}</td><td class="p-2 capitalize">{{row.status.replaceAll('_',' ')}}</td><td class="p-2">{{row.item_count}}</td><td class="p-2 font-mono">{{row.total_amount}}</td></tr><tr v-if="!companyItemReport.length"><td colspan="6" class="p-4 text-slate-500">No company items available for reporting.</td></tr></tbody></table></div>
</section>
<div class="mt-5 space-y-3">
<article v-for="item in companyItems" :key="item.uuid" class="rounded-lg border border-slate-800 p-4">
<div class="flex flex-wrap justify-between gap-2"><div><strong class="capitalize">{{item.item_type}} · {{item.category}}</strong><p class="mt-1 text-sm">{{item.description}}</p><p class="mt-1 text-xs text-slate-500">{{item.effective_date}} · {{item.currency_code}} {{item.amount}} · Maker: {{item.creator?.name??'Unavailable'}}</p><p class="text-xs text-slate-500">{{item.primary_account.code}} / {{item.counter_account.code}}</p></div><span class="text-xs uppercase text-amber-300">{{item.status.replaceAll('_',' ')}}</span></div>
<p v-if="item.review_note" class="mt-2 text-xs text-slate-400">Review: {{item.review_note}}</p>
<p v-if="item.revisionOf" class="mt-1 text-xs text-sky-300">Revision of: {{item.revisionOf.uuid}}</p>
<p v-if="item.revision" class="mt-1 text-xs text-sky-300">Revised as: {{item.revision.uuid}}</p>
<p v-if="item.cancellation_reason" class="mt-2 text-xs text-rose-300">Cancellation: {{item.cancellation_reason}}</p>
<p v-if="item.journal" class="mt-2 text-xs text-slate-400">Ledger: {{item.journal.entry_number}} · {{item.journal.status}}</p>
<div v-if="abilities.readCompanyEvidence && item.evidence?.length" class="mt-3 space-y-1"><p class="text-xs font-semibold text-slate-400">Private supporting evidence</p><a v-for="file in item.evidence" :key="file.uuid" :href="'/finance/company-items/'+item.uuid+'/evidence/'+file.uuid" class="block text-sm text-amber-300 underline">{{file.original_filename}} · {{Math.ceil(file.file_size/1024)}} KB</a></div>
<form v-if="abilities.uploadCompanyEvidence && item.status==='draft' && item.created_by===currentUserId" @submit.prevent="uploadCompanyEvidence(item.uuid)" class="mt-3 flex flex-wrap items-center gap-2"><input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required @change="selectEvidenceFile" class="max-w-full text-xs text-slate-300 file:mr-3 file:rounded file:border-0 file:bg-slate-700 file:px-3 file:py-2 file:text-slate-100"><button :disabled="evidenceForm.processing || !evidenceForm.evidence" class="rounded border border-slate-700 px-3 py-2 text-xs text-amber-300">Upload private evidence</button><span class="text-xs text-slate-500">PDF/JPEG/PNG/WebP · max 5 MB</span><p v-for="(error,key) in evidenceForm.errors" :key="key" class="w-full text-xs text-rose-300">{{error}}</p></form>
<div class="mt-3 flex flex-wrap items-center gap-3">
<button v-if="abilities.submitCompanyItems && item.status==='draft' && item.created_by===currentUserId" @click="submitCompanyItem(item.uuid)" class="text-sm text-amber-300">Submit for review</button>
<button v-if="abilities.createCompanyItems && item.status==='rejected' && item.created_by===currentUserId && !item.revision" @click="prepareCompanyRevision(item)" class="text-sm text-sky-300">Prepare corrected revision</button>
<button v-if="abilities.cancelCompanyItems && ['draft','rejected'].includes(item.status) && item.created_by===currentUserId" @click="cancelCompanyItem(item.uuid)" class="text-sm text-rose-300">Cancel item</button>
<form v-if="abilities.reviewCompanyItems && item.status==='in_review' && item.created_by!==currentUserId" @submit.prevent="reviewCompanyItem(item.uuid)" class="flex flex-wrap gap-2">
<select v-model="companyReviewForm.decision" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="approve">Approve</option><option value="reject">Reject</option></select>
<input v-model="companyReviewForm.note" required minlength="8" maxlength="500" placeholder="Independent review rationale" class="min-w-52 rounded border border-slate-700 bg-slate-950 p-2 text-sm">
<button class="rounded bg-amber-400 px-3 py-2 text-sm font-semibold text-slate-950">Record review</button>
</form>
<button v-if="abilities.postCompanyItems && item.status==='approved' && !item.journal" @click="createCompanyJournal(item.uuid)" class="text-sm text-amber-300">Create ledger draft</button>
<button v-if="abilities.postCompanyItems && item.status==='approved' && item.journal?.status==='posted'" @click="markCompanyItemPosted(item.uuid)" class="text-sm text-emerald-300">Confirm linked posting</button>
</div>
</article>
<p v-if="!companyItems.length" class="text-sm text-slate-500">No company revenue or expense items recorded.</p>
</div>
</section>

<p class="mt-8 text-xs text-slate-500">Posted journals are immutable. Reversals are temporarily disabled pending a separately reviewed reversal workflow. This control centre does not execute payments, investments or trades.</p>
</section>
</main>
</template>
