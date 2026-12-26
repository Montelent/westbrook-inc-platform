<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

type BankAccount = {id:number;name:string;institution_name:string|null;masked_reference:string;currency_code:string;status:string;imports_count:number;ledger_account:{code:string;name:string}};
type StatementImport = {id:number;uuid:string;period_start:string;period_end:string;original_filename:string;record_count:number;status:string;imported_at:string;lines_count:number;bank_account:{name:string;masked_reference:string;currency_code:string};importer?:{name:string}|null};
type LedgerAccount = {id:number;code:string;name:string;currency_code:string};
type JournalCandidate = {id:number;ledger_account_id:number;currency_code:string;debit:string;credit:string;account:{code:string;name:string};entry:{entry_number:string;description:string;effective_date:string;source_reference:string|null}};
type StatementLine = {id:number;transaction_date:string;external_reference:string|null;description:string;currency_code:string;amount:string;status:string;exclusion_reason:string|null;matched_journal_line_id:number|null;matched_journal_line?:{id:number;entry?:{entry_number:string}}|null};
type Reconciliation = {id:number;uuid:string;start_date:string;end_date:string;status:string;prepared_by:number;review_note:string|null;bank_account:{id:number;name:string;masked_reference:string;currency_code:string;ledger_account_id:number};preparer?:{name:string}|null;reviewer?:{name:string}|null;statement_lines_count:number;matched_lines_count:number;excluded_lines_count:number;unmatched_lines_count:number;statement_lines:StatementLine[]};
const { bankAccounts, imports, currencies, ledgerAccounts, abilities, reconciliations, journalCandidates, currentUserId } = defineProps<{
 bankAccounts:BankAccount[]; imports:StatementImport[]; currencies:Array<{code:string;name:string}>; ledgerAccounts:LedgerAccount[];
 abilities:{manageAccounts:boolean;importStatements:boolean;manageReconciliations:boolean;reviewReconciliations:boolean}; reconciliations:Reconciliation[]; journalCandidates:JournalCandidate[]; currentUserId:number;
}>();
const accountForm=useForm({name:'',institution_name:'',masked_reference:'',currency_code:'',ledger_account_id:''});
const importForm=useForm<{file:File|null;period_start:string;period_end:string}>({file:null,period_start:'',period_end:''});
const selectedBankAccount=useForm({bank_account_id:''});
function createBankAccount(){accountForm.post('/finance/treasury/accounts',{preserveScroll:true,onSuccess:()=>accountForm.reset()});}
function setFile(event:Event){const input=event.target as HTMLInputElement;importForm.file=input.files?.[0]??null;}
function importStatement(){if(!selectedBankAccount.bank_account_id)return;importForm.post('/finance/treasury/accounts/'+selectedBankAccount.bank_account_id+'/statements',{forceFormData:true,preserveScroll:true,onSuccess:()=>{importForm.reset();}});}
const reconciliationForm=useForm({bank_account_id:'',start_date:'',end_date:''});
const matchInputs=reactive<Record<number,string>>({});
const excludeInputs=reactive<Record<number,string>>({});
const reviewInputs=reactive<Record<number,{decision:string;note:string}>>({});
function createReconciliation(){reconciliationForm.post('/finance/treasury/reconciliations',{preserveScroll:true,onSuccess:()=>reconciliationForm.reset()});}
function candidatesFor(reconciliation:Reconciliation,line:StatementLine){return journalCandidates.filter(candidate=>candidate.ledger_account_id===reconciliation.bank_account.ledger_account_id&&candidate.currency_code===line.currency_code&&candidate.entry.effective_date>=reconciliation.start_date&&candidate.entry.effective_date<=reconciliation.end_date&&candidateMatches(candidate,line));}
function normalizeDecimal(value:string){const negative=value.startsWith('-');const raw=negative?value.slice(1):value;const [whole,fraction='']=raw.split('.');const normalizedWhole=whole.replace(/^0+(?=\\d)/,'');const normalizedFraction=fraction.replace(/0+$/,'');return (negative?'-':'')+normalizedWhole+(normalizedFraction?'.'+normalizedFraction:'');}
function candidateMatches(candidate:JournalCandidate,line:StatementLine){const amount=normalizeDecimal(line.amount);const debit=normalizeDecimal(candidate.debit);const credit=normalizeDecimal(candidate.credit);return amount.startsWith('-')?debit==='0'&&credit===normalizeDecimal(amount.slice(1)):credit==='0'&&debit===amount;}
function matchLine(reconciliation:Reconciliation,line:StatementLine){const journalLineId=Number(matchInputs[line.id]);if(!journalLineId)return;router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/lines/'+line.id+'/match',{journal_line_id:journalLineId},{preserveScroll:true});}
function excludeLine(reconciliation:Reconciliation,line:StatementLine){const reason=excludeInputs[line.id]??'';if(!reason.trim())return;router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/lines/'+line.id+'/exclude',{reason},{preserveScroll:true});}
function unmatchLine(reconciliation:Reconciliation,line:StatementLine){router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/lines/'+line.id+'/unmatch',{}, {preserveScroll:true});}
function reincludeLine(reconciliation:Reconciliation,line:StatementLine){router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/lines/'+line.id+'/reinclude',{}, {preserveScroll:true});}
function submitReconciliation(reconciliation:Reconciliation){router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/submit',{}, {preserveScroll:true});}
function reviewState(id:number){if(!reviewInputs[id])reviewInputs[id]={decision:'approve',note:''};return reviewInputs[id];}
function reviewReconciliation(reconciliation:Reconciliation){const state=reviewState(reconciliation.id);router.post('/finance/treasury/reconciliations/'+reconciliation.uuid+'/review',state,{preserveScroll:true});}
</script>

<template>
<Head title="Treasury and statements" />
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
<section class="mx-auto max-w-7xl">
<header class="flex flex-wrap items-center justify-between gap-4">
<div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / TREASURY</p><h1 class="mt-2 text-3xl font-semibold">Treasury accounts and statements</h1><p class="mt-2 max-w-2xl text-sm text-slate-400">Register masked bank-account references and import canonical statements into private storage. Imports do not post or reconcile transactions.</p></div>
<a href="/finance" class="text-sm text-amber-300">Back to finance</a>
</header>

<section v-if="abilities.manageAccounts" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Register bank or custodian account</h2>
<form @submit.prevent="createBankAccount" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
<input v-model="accountForm.name" required maxlength="120" placeholder="Account display name" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="accountForm.institution_name" maxlength="120" placeholder="Bank or custodian name" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="accountForm.masked_reference" required maxlength="64" placeholder="Masked reference (e.g. •••• 1234)" class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<select v-model="accountForm.currency_code" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Account currency</option><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{currency.code}} · {{currency.name}}</option></select>
<select v-model="accountForm.ledger_account_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Mapped cash ledger account</option><option v-for="account in ledgerAccounts" :key="account.id" :value="String(account.id)">{{account.code}} · {{account.name}} ({{account.currency_code}})</option></select>
<button :disabled="accountForm.processing" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Register account</button>
<p v-for="(error,key) in accountForm.errors" :key="key" class="text-sm text-rose-300 sm:col-span-2 lg:col-span-3">{{error}}</p>
</form>
<p class="mt-3 text-xs text-slate-500">Only a masked reference is stored. Never enter a full account number, login credential, card number, PIN, API key or password.</p>
</section>

<section v-if="abilities.importStatements" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Import statement CSV</h2>
<form @submit.prevent="importStatement" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<select v-model="selectedBankAccount.bank_account_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Choose bank account</option><option v-for="account in bankAccounts.filter(item=>item.status==='active')" :key="account.id" :value="String(account.id)">{{account.name}} · {{account.masked_reference}}</option></select>
<input v-model="importForm.period_start" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="importForm.period_end" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input type="file" accept=".csv,text/csv" required @change="setFile" class="rounded-lg border border-slate-700 bg-slate-950 p-2 text-sm">
<button :disabled="importForm.processing || !importForm.file" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950 sm:col-span-2 lg:col-span-4">Import statement</button>
<p v-for="(error,key) in importForm.errors" :key="key" class="text-sm text-rose-300 sm:col-span-2 lg:col-span-4">{{error}}</p>
</form>
<div class="mt-4 rounded-lg border border-slate-800 bg-slate-950 p-3"><p class="text-sm font-medium">Required CSV columns, in this exact order</p><code class="mt-2 block overflow-x-auto text-xs text-amber-200">transaction_date,value_date,reference,description,currency_code,amount</code><p class="mt-2 text-xs text-slate-500">Dates: YYYY-MM-DD. Amounts: signed decimal strings (positive inflow, negative outflow), up to 8 decimal places. Max 10 MB and 5,000 rows. Duplicate files are ignored by SHA-256.</p></div>
</section>


<section v-if="abilities.manageReconciliations" class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Create bank reconciliation</h2>
<form @submit.prevent="createReconciliation" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<select v-model="reconciliationForm.bank_account_id" required class="rounded-lg border border-slate-700 bg-slate-950 p-3"><option value="">Choose treasury account</option><option v-for="account in bankAccounts.filter(item=>item.status==='active')" :key="account.id" :value="String(account.id)">{{account.name}} · {{account.currency_code}}</option></select>
<input v-model="reconciliationForm.start_date" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<input v-model="reconciliationForm.end_date" type="date" required class="rounded-lg border border-slate-700 bg-slate-950 p-3">
<button :disabled="reconciliationForm.processing" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Create reconciliation</button>
<p v-for="(error,key) in reconciliationForm.errors" :key="key" class="text-sm text-rose-300 sm:col-span-2 lg:col-span-4">{{error}}</p>
</form>
<p class="mt-3 text-xs text-slate-500">The selected range must fit within one open accounting period and contain imported, unassigned statement lines. Overlapping reconciliations are blocked.</p>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Reconciliation work queue</h2>
<div class="mt-4 space-y-5">
<article v-for="reconciliation in reconciliations" :key="reconciliation.id" class="rounded-xl border border-slate-800 p-4">
<header class="flex flex-wrap items-start justify-between gap-3">
<div><h3 class="font-semibold">{{reconciliation.bank_account.name}} · {{reconciliation.bank_account.masked_reference}}</h3><p class="text-sm text-slate-400">{{reconciliation.start_date}} – {{reconciliation.end_date}} · Prepared by {{reconciliation.preparer?.name??'Unavailable'}}</p><p class="mt-1 text-xs text-slate-500">{{reconciliation.statement_lines_count}} lines · {{reconciliation.matched_lines_count}} matched · {{reconciliation.excluded_lines_count}} excluded · {{reconciliation.unmatched_lines_count}} unresolved</p><p v-if="reconciliation.review_note" class="mt-1 text-xs text-amber-200">Review note: {{reconciliation.review_note}}</p></div>
<span class="text-xs uppercase tracking-wider text-amber-300">{{reconciliation.status}}</span>
</header>
<div v-if="reconciliation.statement_lines.length" class="mt-4 space-y-3">
<div v-for="line in reconciliation.statement_lines" :key="line.id" class="rounded-lg border border-slate-800 bg-slate-950 p-3">
<div class="flex flex-wrap items-start justify-between gap-2">
<div><p class="font-medium">{{line.transaction_date}} · {{line.description}}</p><p class="text-xs text-slate-500">Statement line #{{line.id}} · Ref {{line.external_reference??'—'}}</p></div>
<div class="text-right"><p class="font-mono" :class="line.amount.startsWith('-')?'text-rose-300':'text-emerald-300'">{{line.amount}} {{line.currency_code}}</p><p class="text-xs uppercase text-slate-500">{{line.status}}</p></div>
</div>
<div v-if="line.status==='matched'" class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-emerald-300"><span>Matched to ledger line #{{line.matched_journal_line_id}} · {{line.matched_journal_line?.entry?.entry_number??''}}</span><button v-if="reconciliation.status==='draft' && abilities.manageReconciliations" @click="unmatchLine(reconciliation,line)" class="text-amber-300 underline">Unmatch</button></div>
<div v-else-if="line.status==='excluded'" class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-200"><span>Excluded: {{line.exclusion_reason}}</span><button v-if="reconciliation.status==='draft' && abilities.manageReconciliations" @click="reincludeLine(reconciliation,line)" class="text-amber-300 underline">Re-include</button></div>
<div v-else-if="reconciliation.status==='draft' && abilities.manageReconciliations" class="mt-3 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
<div><select v-model="matchInputs[line.id]" class="w-full rounded-lg border border-slate-700 bg-slate-900 p-2 text-xs"><option value="">Choose exact posted ledger line</option><option v-for="candidate in candidatesFor(reconciliation,line)" :key="candidate.id" :value="String(candidate.id)">#{{candidate.id}} · {{candidate.entry.entry_number}} · {{candidate.entry.effective_date}} · Dr {{candidate.debit}} / Cr {{candidate.credit}}</option></select><input v-model="matchInputs[line.id]" type="number" min="1" placeholder="Or enter journal line ID" class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-900 p-2 text-xs"><p v-if="!candidatesFor(reconciliation,line).length" class="mt-1 text-xs text-slate-500">No exact recent candidate is displayed; you can enter a journal line ID manually. The server validates every match.</p></div>
<button @click="matchLine(reconciliation,line)" class="rounded-lg border border-emerald-700 px-3 py-2 text-xs text-emerald-300">Match</button>
<div class="sm:col-span-2 flex flex-wrap gap-2"><input v-model="excludeInputs[line.id]" maxlength="500" placeholder="Reason if this item must be excluded" class="min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-900 p-2 text-xs"><button @click="excludeLine(reconciliation,line)" class="rounded-lg border border-amber-700 px-3 py-2 text-xs text-amber-300">Exclude with reason</button></div>
</div>
</div>
</div>
<p v-else class="mt-3 text-sm text-slate-500">No statement lines were attached to this reconciliation.</p>
<div v-if="reconciliation.statement_lines_count>reconciliation.statement_lines.length" class="mt-2 text-xs text-slate-500">Showing the first {{reconciliation.statement_lines.length}} of {{reconciliation.statement_lines_count}} lines.</div>
<div class="mt-4 flex flex-wrap items-center gap-3">
<button v-if="reconciliation.status==='draft' && reconciliation.prepared_by===currentUserId && abilities.manageReconciliations" @click="submitReconciliation(reconciliation)" class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Submit for independent review</button>
<div v-if="reconciliation.status==='in_review' && reconciliation.prepared_by!==currentUserId && abilities.reviewReconciliations" class="flex flex-wrap items-center gap-2">
<select v-model="reviewState(reconciliation.id).decision" class="rounded-lg border border-slate-700 bg-slate-950 p-2 text-sm"><option value="approve">Approve</option><option value="reject">Reject and return</option></select>
<input v-model="reviewState(reconciliation.id).note" maxlength="1000" placeholder="Independent review rationale" class="min-w-[220px] rounded-lg border border-slate-700 bg-slate-950 p-2 text-sm">
<button @click="reviewReconciliation(reconciliation)" class="rounded-lg border border-amber-500 px-3 py-2 text-sm text-amber-300">Record review</button>
</div>
</div>
</article>
<p v-if="!reconciliations.length" class="text-sm text-slate-500">No reconciliations created yet.</p>
</div>
<p class="mt-4 text-xs text-slate-500">Matching requires an exact signed amount, currency, cash ledger account and posted journal within the date range. Every unresolved line must be matched or excluded with a reason. A different user must review the submitted reconciliation.</p>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Treasury accounts</h2>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[680px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Account</th><th class="p-2">Institution</th><th class="p-2">Masked reference</th><th class="p-2">Currency</th><th class="p-2">Ledger mapping</th><th class="p-2">Imports</th><th class="p-2">Status</th></tr></thead><tbody><tr v-for="account in bankAccounts" :key="account.id" class="border-t border-slate-800"><td class="p-2">{{account.name}}</td><td class="p-2">{{account.institution_name??'—'}}</td><td class="p-2 font-mono">{{account.masked_reference}}</td><td class="p-2">{{account.currency_code}}</td><td class="p-2">{{account.ledger_account.code}} · {{account.ledger_account.name}}</td><td class="p-2">{{account.imports_count}}</td><td class="p-2">{{account.status}}</td></tr><tr v-if="!bankAccounts.length"><td colspan="7" class="p-4 text-slate-500">No treasury accounts registered.</td></tr></tbody></table></div>
</section>

<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Statement import history</h2>
<div class="mt-4 space-y-2"><article v-for="item in imports" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-800 p-3"><div><strong>{{item.bank_account.name}} · {{item.original_filename}}</strong><p class="text-sm text-slate-400">{{item.period_start}} – {{item.period_end}} · {{item.record_count}} rows · {{item.bank_account.masked_reference}}</p><p class="text-xs text-slate-500">Imported by {{item.importer?.name??'Unavailable'}} · {{item.imported_at}}</p></div><span class="text-xs uppercase text-amber-300">{{item.status}}</span></article><p v-if="!imports.length" class="text-sm text-slate-500">No statements imported yet.</p></div>
</section>
<p class="mt-8 text-xs text-slate-500">Statement ingestion is not reconciliation. Imported transactions remain unmatched and do not change ledger balances or initiate any payment.</p>
</section>
</main>
</template>
