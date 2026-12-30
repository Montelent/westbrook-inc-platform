<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Currency = { code: string; name: string; minor_units: number };
type Projection = {
    currency_code: string;
    initial_capital: number;
    monthly_contribution: number;
    duration_months: number;
    annual_return_rate: number;
    annual_management_fee_rate: number;
    profit_share_rate: number;
    total_contributions: number;
    gross_projected_value: number;
    projected_value_before_profit_share: number;
    estimated_management_fees: number;
    estimated_profit_share: number;
    estimated_total_fees: number;
    estimated_net_gain: number;
    final_projected_value: number;
    estimated_net_return_percent: number;
    yearly_projection: Array<{ month: number; period: string; projected_value_before_profit_share: number; gross_projected_value: number; cumulative_management_fees: number }>;
    assumptions: string[];
};
const props = defineProps<{ currencies: Currency[]; inputs: Record<string, string | number> | null; result: Projection | null }>();
const defaultCurrency = props.currencies.find((currency) => currency.code === 'NGN')?.code || props.currencies[0]?.code || 'USD';
const form = useForm({
    initial_capital: props.inputs?.initial_capital ?? 1000000,
    monthly_contribution: props.inputs?.monthly_contribution ?? 0,
    annual_return_rate: props.inputs?.annual_return_rate ?? 8,
    annual_management_fee_rate: props.inputs?.annual_management_fee_rate ?? 1,
    profit_share_rate: props.inputs?.profit_share_rate ?? 20,
    duration_months: props.inputs?.duration_months ?? 60,
    currency_code: props.inputs?.currency_code ?? defaultCurrency,
});
function calculate() {
    form.post('/investment-projection/calculate', { preserveScroll: true });
}
function formatMoney(value: number, currencyCode: string) {
    const currency = props.currencies.find((item) => item.code === currencyCode);
    return new Intl.NumberFormat(undefined, { style: 'currency', currency: currencyCode, minimumFractionDigits: currency?.minor_units ?? 2, maximumFractionDigits: currency?.minor_units ?? 2 }).format(value);
}
</script>

<template>
    <Head title="Hypothetical investment projection" />
    <main class="min-h-screen bg-slate-950 px-4 py-10 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-6xl space-y-8">
            <header class="max-w-3xl">
                <a href="/" class="text-sm text-emerald-300">← WESTBROOK INC. home</a>
                <p class="mt-5 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">Planning tool</p>
                <h1 class="mt-2 text-3xl font-semibold sm:text-4xl">Investment projection calculator</h1>
                <p class="mt-3 text-sm leading-6 text-slate-400">Explore hypothetical investment outcomes using assumptions you provide. This calculator does not predict actual performance or promise returns.</p>
            </header>

            <section class="grid gap-6 lg:grid-cols-[0.9fr_1.1fr]">
                <form class="space-y-4 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-7" @submit.prevent="calculate">
                    <h2 class="text-lg font-semibold">Projection assumptions</h2>
                    <label class="block text-sm"><span class="text-slate-300">Currency</span><select v-model="form.currency_code" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><option v-for="currency in currencies" :key="currency.code" :value="currency.code">{{ currency.code }} · {{ currency.name }}</option></select></label>
                    <label class="block text-sm"><span class="text-slate-300">Initial capital</span><input v-model="form.initial_capital" type="number" min="0" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                    <label class="block text-sm"><span class="text-slate-300">Monthly contribution</span><input v-model="form.monthly_contribution" type="number" min="0" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                    <label class="block text-sm"><span class="text-slate-300">Assumed annual return (%)</span><input v-model="form.annual_return_rate" type="number" min="-100" max="100" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /><span class="mt-1 block text-xs text-slate-500">May be positive or negative; this is an assumption, not a forecast.</span></label>
                    <label class="block text-sm"><span class="text-slate-300">Annual management fee (%)</span><input v-model="form.annual_management_fee_rate" type="number" min="0" max="10" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                    <label class="block text-sm"><span class="text-slate-300">Profit-sharing rate (%)</span><input v-model="form.profit_share_rate" type="number" min="0" max="100" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                    <label class="block text-sm"><span class="text-slate-300">Duration (months)</span><input v-model="form.duration_months" type="number" min="1" max="600" step="1" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                    <button :disabled="form.processing" class="w-full rounded-lg bg-emerald-700 px-4 py-3 text-sm font-semibold disabled:opacity-40">Calculate hypothetical projection</button>
                    <p v-if="Object.keys(form.errors).length" class="text-xs text-rose-300">{{ Object.values(form.errors)[0] }}</p>
                </form>

                <section class="space-y-4">
                    <div class="rounded-2xl border border-amber-900/70 bg-amber-950/20 p-4 text-xs leading-5 text-amber-200">Illustrative only. Actual investment returns may be lower or negative. This calculation excludes taxes, inflation, FX changes, market liquidity, additional fees and any fees or profit-sharing terms not entered above.</div>
                    <div v-if="result" class="space-y-4">
                        <div class="rounded-2xl border border-emerald-900 bg-slate-900 p-5"><p class="text-xs text-slate-400">Final hypothetical value after entered fees</p><p class="mt-2 text-3xl font-semibold text-emerald-300">{{ formatMoney(result.final_projected_value, result.currency_code) }}</p><p class="mt-2 text-xs text-slate-500">Estimated net gain: {{ formatMoney(result.estimated_net_gain, result.currency_code) }} · {{ result.estimated_net_return_percent }}% of contributed capital</p></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Total contributions</p><p class="mt-1 text-lg font-semibold">{{ formatMoney(result.total_contributions, result.currency_code) }}</p></div>
                            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Gross projected value</p><p class="mt-1 text-lg font-semibold">{{ formatMoney(result.gross_projected_value, result.currency_code) }}</p></div>
                            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Management fees</p><p class="mt-1 text-lg font-semibold">{{ formatMoney(result.estimated_management_fees, result.currency_code) }}</p></div>
                            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-500">Profit share</p><p class="mt-1 text-lg font-semibold">{{ formatMoney(result.estimated_profit_share, result.currency_code) }}</p></div>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Yearly projection checkpoints</h2><div class="mt-3 overflow-x-auto"><table class="w-full text-left text-xs"><thead class="text-slate-500"><tr><th class="py-2">Period</th><th class="py-2 text-right">Gross value</th><th class="py-2 text-right">After management fees</th><th class="py-2 text-right">Fees to date</th></tr></thead><tbody><tr v-for="point in result.yearly_projection" :key="point.month" class="border-t border-slate-800"><td class="py-2">{{ point.period }}</td><td class="py-2 text-right">{{ formatMoney(point.gross_projected_value, result.currency_code) }}</td><td class="py-2 text-right">{{ formatMoney(point.projected_value_before_profit_share, result.currency_code) }}</td><td class="py-2 text-right">{{ formatMoney(point.cumulative_management_fees, result.currency_code) }}</td></tr></tbody></table></div></div>
                    </div>
                    <div v-else class="flex min-h-72 items-center justify-center rounded-2xl border border-dashed border-slate-700 bg-slate-900/50 p-8 text-center text-sm text-slate-500">Enter assumptions and calculate to see an illustrative projection.</div>
                </section>
            </section>
            <p class="text-xs leading-5 text-slate-500">The calculator assumes monthly compounding, contributions at month-end, management fees charged monthly against opening balance and profit sharing applied only to positive gains after management fees. Results are hypothetical and are not investment advice, an offer, a commitment or a guarantee.</p>
        </div>
    </main>
</template>
