<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Snapshot = { uuid: string; as_of_at: string; ledger_balance: string; available_balance: string; source_type: string; source_reference: string; review: { decision: string; note: string; reviewed_at: string } | null };
type Account = { uuid: string; currency_code: string; custodian_name: string; account_reference_masked: string; account_type: string; status: string; portfolio: { portfolio_code: string; name: string }; currency: { code: string; name: string }; snapshots: Snapshot[] };
const props = defineProps<{
    accounts: Account[];
    portfolios: Array<{ uuid: string; portfolio_code: string; name: string; base_currency_code: string }>;
    currencies: Array<{ code: string; name: string }>;
    permissions: { manage: boolean; record: boolean; review: boolean };
}>();
const accountForm = useForm({ portfolio_uuid: '', currency_code: 'USD', custodian_name: '', account_reference_masked: '', account_type: 'operating' });
const snapshotForm = useForm({ as_of_at: new Date().toISOString().slice(0, 16), ledger_balance: '', available_balance: '', source_type: 'manual', source_reference: '', payload_hash: '' });
const reviewForm = useForm({ decision: 'accept', note: '' });
function createAccount() { accountForm.post('/portfolio-cash/accounts'); }
function recordSnapshot(uuid: string) { snapshotForm.post('/portfolio-cash/accounts/' + uuid + '/snapshots', { preserveScroll: true }); }
function reviewSnapshot(uuid: string, decision: 'accept' | 'quarantine') {
    reviewForm.decision = decision;
    const note = window.prompt('Enter independent cash-balance review rationale (8+ characters):');
    if (!note || note.trim().length < 8) return;
    reviewForm.note = note;
    reviewForm.post('/portfolio-cash/snapshots/' + uuid + '/review', { preserveScroll: true, onSuccess: () => reviewForm.reset() });
}
</script>

<template>
    <Head title="Portfolio cash accounts" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/management" class="text-sm text-emerald-300">← Management workspace</a>
                <h1 class="mt-4 text-3xl font-semibold">Portfolio cash accounts</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Register masked custodian account references and independently reviewed balance snapshots. This is a records foundation, not a bank connection or payment system.</p>
                <p class="mt-2 text-xs text-amber-300">Never enter full bank account numbers, card details, passwords or payment credentials.</p>
            </header>

            <section v-if="permissions.manage" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">Register cash account reference</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="createAccount">
                    <select v-model="accountForm.portfolio_uuid" required class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">Select active portfolio</option><option v-for="portfolio in portfolios" :key="portfolio.uuid" :value="portfolio.uuid">{{ portfolio.portfolio_code }} · {{ portfolio.name }}</option></select>
                    <select v-model="accountForm.currency_code" required class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option></select>
                    <input v-model="accountForm.custodian_name" required maxlength="180" placeholder="Custodian / bank name" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                    <input v-model="accountForm.account_reference_masked" required maxlength="64" placeholder="Masked reference only (e.g. ****4821)" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                    <select v-model="accountForm.account_type" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="operating">Operating</option><option value="settlement">Settlement</option><option value="reserve">Reserve</option></select>
                    <button :disabled="accountForm.processing" class="rounded bg-indigo-600 px-4 py-2 text-sm font-semibold">Create cash account</button>
                </form>
            </section>

            <section class="space-y-4">
                <article v-for="account in accounts" :key="account.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="flex flex-wrap justify-between gap-3"><div><p class="font-mono text-xs text-cyan-300">{{ account.portfolio.portfolio_code }} · {{ account.currency_code }}</p><h2 class="mt-1 text-lg font-semibold">{{ account.custodian_name }} · {{ account.account_reference_masked }}</h2><p class="mt-1 text-xs text-slate-400">{{ account.account_type }} · {{ account.status }}</p></div><span class="text-xs text-slate-500">{{ account.currency.name }}</span></div>

                    <form v-if="permissions.record && account.status === 'active'" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="recordSnapshot(account.uuid)">
                        <input v-model="snapshotForm.as_of_at" type="datetime-local" required class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                        <input v-model="snapshotForm.ledger_balance" type="number" step="0.0000000001" required placeholder="Ledger balance" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                        <input v-model="snapshotForm.available_balance" type="number" min="0" step="0.0000000001" required placeholder="Available balance" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                        <select v-model="snapshotForm.source_type" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="manual">Manual</option><option value="statement">Statement-derived</option><option value="provider">Provider-derived</option></select>
                        <input v-model="snapshotForm.source_reference" required maxlength="180" placeholder="Statement / source reference" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                        <input v-model="snapshotForm.payload_hash" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" placeholder="SHA-256 source hash" class="rounded border border-slate-700 bg-slate-950 p-2 text-sm" />
                        <button :disabled="snapshotForm.processing" class="rounded border border-emerald-700 px-4 py-2 text-sm text-emerald-300">Record balance snapshot</button>
                    </form>

                    <div class="mt-5"><h3 class="mb-2 text-sm font-semibold">Recent balance snapshots</h3><div v-for="snapshot in account.snapshots" :key="snapshot.uuid" class="border-t border-slate-800 py-3"><div class="flex flex-wrap justify-between gap-2"><p class="text-sm">{{ snapshot.as_of_at }} · Ledger {{ snapshot.ledger_balance }} · Available {{ snapshot.available_balance }} {{ account.currency_code }}</p><span class="text-xs text-slate-400">{{ snapshot.review?.decision || 'unreviewed' }}</span></div><p class="mt-1 text-xs text-slate-500">{{ snapshot.source_type }} · {{ snapshot.source_reference }}</p><div v-if="!snapshot.review && permissions.review" class="mt-2 flex gap-2"><button @click="reviewSnapshot(snapshot.uuid, 'accept')" class="rounded bg-emerald-700 px-3 py-1 text-xs">Accept</button><button @click="reviewSnapshot(snapshot.uuid, 'quarantine')" class="rounded bg-rose-800 px-3 py-1 text-xs">Quarantine</button></div><p v-if="snapshot.review?.note" class="mt-1 text-xs text-slate-500">{{ snapshot.review.note }}</p></div><p v-if="!account.snapshots.length" class="text-xs text-slate-500">No cash balance snapshots recorded.</p></div>
                </article>
                <p v-if="!accounts.length" class="rounded-xl border border-slate-800 p-5 text-sm text-slate-400">No portfolio cash accounts are registered.</p>
            </section>
        </div>
    </main>
</template>
