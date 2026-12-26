<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type BankAccount = {id:number;name:string;institution_name:string|null;masked_reference:string;currency_code:string;status:string;imports_count:number;ledger_account:{code:string;name:string}};
type StatementImport = {id:number;uuid:string;period_start:string;period_end:string;original_filename:string;record_count:number;status:string;imported_at:string;lines_count:number;bank_account:{name:string;masked_reference:string;currency_code:string};importer?:{name:string}|null};
type LedgerAccount = {id:number;code:string;name:string;currency_code:string};
const { bankAccounts, imports, currencies, ledgerAccounts, abilities } = defineProps<{
 bankAccounts:BankAccount[]; imports:StatementImport[]; currencies:Array<{code:string;name:string}>; ledgerAccounts:LedgerAccount[];
 abilities:{manageAccounts:boolean;importStatements:boolean};
}>();
const accountForm=useForm({name:'',institution_name:'',masked_reference:'',currency_code:'',ledger_account_id:''});
const importForm=useForm<{file:File|null;period_start:string;period_end:string}>({file:null,period_start:'',period_end:''});
const selectedBankAccount=useForm({bank_account_id:''});
function createBankAccount(){accountForm.post('/finance/treasury/accounts',{preserveScroll:true,onSuccess:()=>accountForm.reset()});}
function setFile(event:Event){const input=event.target as HTMLInputElement;importForm.file=input.files?.[0]??null;}
function importStatement(){if(!selectedBankAccount.bank_account_id)return;importForm.post('/finance/treasury/accounts/'+selectedBankAccount.bank_account_id+'/statements',{forceFormData:true,preserveScroll:true,onSuccess:()=>{importForm.reset();}});}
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
