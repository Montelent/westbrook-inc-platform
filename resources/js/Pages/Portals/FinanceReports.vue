<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Account={id:number;code:string;name:string;account_type:string};
type Currency={code:string;name:string};
type Period={id:number;label:string;starts_on:string;ends_on:string;status:string};
type TrialRow={account_id:number;code:string;name:string;account_type:string;normal_balance:string;currency_code:string;opening_debit:string;opening_credit:string;period_debit:string;period_credit:string;closing_debit:string;closing_credit:string};
type ActivityPage={data:Array<{journal_uuid:string;entry_number:string;journal_description:string;effective_date:string;posted_at:string|null;reversal_of_id:number|null;line_number:number;line_description:string|null;currency_code:string;debit:string;credit:string}>;links:Array<{url:string|null;label:string;active:boolean}>;meta?:{current_page:number;last_page:number}};
const props=defineProps<{filters:{from:string|null;to:string|null;currency:string|null;account_id:number|null};accounts:Account[];currencies:Currency[];periods:Period[];trialBalance:TrialRow[];balanceSheetSummary:Array<{account_type:string;currency_code:string;debit_total:string;credit_total:string;closing_debit:string;closing_credit:string}>;incomeExpense:Array<{account_id:number;code:string;name:string;account_type:string;currency_code:string;debit_total:string;credit_total:string}>;accountActivity:ActivityPage|null;reportBasis:Record<string,string>}>();
const form=reactive({from:props.filters.from??'',to:props.filters.to??'',currency:props.filters.currency??'',account_id:props.filters.account_id?String(props.filters.account_id):'',period_id:''});
function applyFilters(){router.get('/finance/reports',{from:form.from||undefined,to:form.to||undefined,currency:form.currency||undefined,account_id:form.account_id||undefined},{preserveState:true,replace:true});}
function clearFilters(){form.from='';form.to='';form.currency='';form.account_id='';form.period_id='';applyFilters();}
function choosePeriod(){const period=props.periods.find(p=>String(p.id)===form.period_id);if(period){form.from=period.starts_on.slice(0,10);form.to=period.ends_on.slice(0,10);}}
function exportUrl(){const query=new URLSearchParams();if(form.from)query.set('from',form.from);if(form.to)query.set('to',form.to);if(form.currency)query.set('currency',form.currency);return '/finance/reports/trial-balance.csv?'+query.toString();}
function money(value:string){return value??'0.00000000';}
</script>

<template>
<Head title="Financial analytics" />
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
<div class="mx-auto max-w-7xl">
<header class="flex flex-wrap items-center justify-between gap-4">
<div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / FINANCE</p><h1 class="mt-2 text-3xl font-semibold">Financial analytics</h1><p class="mt-2 text-sm text-slate-400">Posted-ledger reporting with currency-separated balances.</p></div>
<a href="/finance" class="text-sm text-amber-300">Back to finance control centre</a>
</header>
<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="font-semibold">Report filters</h2>
<form @submit.prevent="applyFilters" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
<label class="text-xs text-slate-400">Effective date from<input v-model="form.from" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Effective date to<input v-model="form.to" type="date" :min="form.from||undefined" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"></label>
<label class="text-xs text-slate-400">Accounting period<select v-model="form.period_id" @change="choosePeriod" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option value="">Custom date range</option><option v-for="p in periods" :key="p.id" :value="String(p.id)">{{p.label}} · {{p.status}}</option></select></label>
<label class="text-xs text-slate-400">Currency<select v-model="form.currency" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option value="">All currencies (separate)</option><option v-for="c in currencies" :key="c.code" :value="c.code">{{c.code}} · {{c.name}}</option></select></label>
<label class="text-xs text-slate-400">General ledger account<select v-model="form.account_id" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm text-slate-100"><option value="">Choose account</option><option v-for="a in accounts" :key="a.id" :value="String(a.id)">{{a.code}} · {{a.name}}</option></select></label>
<div class="flex items-end gap-2"><button class="rounded bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950">Apply</button><a :href="exportUrl()" class="rounded border border-amber-700 px-3 py-2 text-xs text-amber-300">Export CSV</a><button type="button" @click="clearFilters" class="rounded border border-slate-700 px-3 py-2 text-sm">Clear</button></div>
</form>
</section>
<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Trial balance by account and currency</h2>
<p class="mt-1 text-xs text-slate-400">Opening amounts are posted effective-date activity before the selected start date. Period amounts are within the selected date range. Debit and credit balances remain separate.</p>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[950px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Account</th><th class="p-2">Class</th><th class="p-2">Currency</th><th class="p-2 text-right">Opening Dr</th><th class="p-2 text-right">Opening Cr</th><th class="p-2 text-right">Period Dr</th><th class="p-2 text-right">Period Cr</th><th class="p-2 text-right">Closing Dr</th><th class="p-2 text-right">Closing Cr</th></tr></thead><tbody><tr v-for="(r,i) in trialBalance" :key="r.account_id+'-'+r.currency_code" class="border-t border-slate-800"><td class="p-2">{{r.code}} · {{r.name}}</td><td class="p-2 capitalize">{{r.account_type}}</td><td class="p-2">{{r.currency_code}}</td><td class="p-2 text-right font-mono">{{money(r.opening_debit)}}</td><td class="p-2 text-right font-mono">{{money(r.opening_credit)}}</td><td class="p-2 text-right font-mono">{{money(r.period_debit)}}</td><td class="p-2 text-right font-mono">{{money(r.period_credit)}}</td><td class="p-2 text-right font-mono">{{money(r.closing_debit)}}</td><td class="p-2 text-right font-mono">{{money(r.closing_credit)}}</td></tr><tr v-if="!trialBalance.length"><td colspan="9" class="p-4 text-slate-500">No posted journal activity matches these filters.</td></tr></tbody></table></div>
</section>
<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Balance sheet category totals</h2>
<p class="mt-1 text-xs text-slate-400">As-of balances from posted activity through the selected end date. Only existing asset, liability and equity account classifications are included; no retained-earnings or consolidation assumptions are inferred.</p>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Category</th><th class="p-2">Currency</th><th class="p-2 text-right">Closing Dr</th><th class="p-2 text-right">Closing Cr</th></tr></thead><tbody><tr v-for="r in balanceSheetSummary" :key="r.account_type+'-'+r.currency_code" class="border-t border-slate-800"><td class="p-2 capitalize">{{r.account_type}}</td><td class="p-2">{{r.currency_code}}</td><td class="p-2 text-right font-mono">{{money(r.closing_debit)}}</td><td class="p-2 text-right font-mono">{{money(r.closing_credit)}}</td></tr><tr v-if="!balanceSheetSummary.length"><td colspan="4" class="p-4 text-slate-500">No classified balance sheet activity matches these filters.</td></tr></tbody></table></div>
</section>
<section class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">Company income and expense activity</h2>
<p class="mt-1 text-xs text-slate-400">Posted journal-line movements grouped by the existing chart-of-accounts classification. No fee, tax or FX assumptions are applied.</p>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="text-slate-400"><tr><th class="p-2">Account</th><th class="p-2">Class</th><th class="p-2">Currency</th><th class="p-2 text-right">Debit</th><th class="p-2 text-right">Credit</th></tr></thead><tbody><tr v-for="r in incomeExpense" :key="r.account_id+'-'+r.currency_code" class="border-t border-slate-800"><td class="p-2">{{r.code}} · {{r.name}}</td><td class="p-2 capitalize">{{r.account_type}}</td><td class="p-2">{{r.currency_code}}</td><td class="p-2 text-right font-mono">{{money(r.debit_total)}}</td><td class="p-2 text-right font-mono">{{money(r.credit_total)}}</td></tr><tr v-if="!incomeExpense.length"><td colspan="5" class="p-4 text-slate-500">No classified income or expense postings match these filters.</td></tr></tbody></table></div>
</section>
<section v-if="accountActivity" class="mt-7 rounded-xl border border-slate-800 bg-slate-900 p-5">
<h2 class="text-lg font-semibold">General ledger account activity</h2>
<p class="mt-1 text-xs text-slate-400">Journal effective date and posting timestamp are shown separately. Reversal references remain visible.</p>
<div class="mt-4 space-y-2"><article v-for="(line,i) in accountActivity.data" :key="line.journal_uuid+'-'+line.line_number" class="rounded border border-slate-800 p-3"><div class="flex flex-wrap justify-between gap-2"><strong>{{line.entry_number}} · {{line.journal_description}}</strong><span class="text-xs text-slate-400">{{line.currency_code}}</span></div><p class="mt-1 text-xs text-slate-400">Effective {{line.effective_date}} · Posted {{line.posted_at??'timestamp unavailable'}} · Line {{line.line_number}}</p><p v-if="line.reversal_of_id" class="mt-1 text-xs text-amber-300">Reversal journal (source entry ID {{line.reversal_of_id}})</p><p v-if="line.line_description" class="mt-1 text-sm">{{line.line_description}}</p><p class="mt-2 text-sm font-mono">Dr {{money(line.debit)}} / Cr {{money(line.credit)}}</p></article><p v-if="!accountActivity.data.length" class="text-sm text-slate-500">No posted activity for this account.</p></div>
<div class="mt-4 flex flex-wrap gap-2"><button v-for="link in accountActivity.links" :key="link.label" :disabled="!link.url" @click="link.url&&router.visit(link.url)" class="rounded border border-slate-700 px-3 py-2 text-xs disabled:opacity-40" :class="link.active?'border-amber-400 text-amber-300':''" v-html="link.label"></button></div>
</section>
<section class="mt-7 rounded-xl border border-amber-900/60 bg-slate-900 p-5">
<h2 class="font-semibold text-amber-300">Reporting basis and limitations</h2>
<ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-300"><li v-for="(value,key) in reportBasis" :key="key"><strong class="capitalize">{{key.replaceAll('_',' ')}}:</strong> {{value}}</li><li>Investor capital, investor assets and portfolio performance are not company revenue or expenses.</li><li>These management reports are not audited accounts, statutory statements, tax returns or regulatory filings.</li></ul>
</section>
</div>
</main>
</template>
