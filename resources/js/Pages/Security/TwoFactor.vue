<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
const page = usePage<{ auth: { user: { twoFactorEnabled: boolean } }; flash: { notice?: string } }>();
const enabled = computed(() => page.props.auth.user.twoFactorEnabled);
const qr = ref('');
const recoveryCodes = ref<string[]>([]);
const code = useForm({ code: '' });
const busy = ref(false);
async function loadQr() {
    const response = await fetch('/user/two-factor-qr-code', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (response.ok) qr.value = (await response.json()).svg ?? '';
}
function enable() {
    busy.value = true;
    router.post('/user/two-factor-authentication', {}, {
        onFinish: () => { busy.value = false; void loadQr(); },
    });
}
function confirm() {
    code.post('/user/confirmed-two-factor-authentication', { onSuccess: () => router.reload() });
}
async function showRecoveryCodes() {
    const response = await fetch('/user/two-factor-recovery-codes', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (response.ok) recoveryCodes.value = await response.json();
}
function regenerate() {
    router.post('/user/two-factor-recovery-codes', {}, { onSuccess: showRecoveryCodes });
}
function disable() {
    router.delete('/user/two-factor-authentication', { onSuccess: () => { qr.value = ''; recoveryCodes.value = []; router.reload(); } });
}
if (!enabled.value) void loadQr();
</script>
<template>
<Head title="Account security" />
<main class="min-h-screen bg-slate-950 px-5 py-12 text-slate-100"><section class="mx-auto max-w-3xl rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-5 text-3xl font-semibold">Account security</h1>
<p v-if="page.props.flash.notice" class="mt-4 rounded-lg border border-amber-800 bg-amber-950/40 p-4 text-sm text-amber-200">{{ page.props.flash.notice }}</p>
<div class="mt-8 border-t border-slate-800 pt-6"><h2 class="text-xl font-semibold">Two-factor authentication</h2><p class="mt-2 text-sm text-slate-400">Privileged staff roles must enable and confirm an authenticator app before entering their workspaces.</p>
<div v-if="enabled" class="mt-5 space-y-4"><p class="text-sm text-emerald-300">Two-factor authentication is enabled and confirmed.</p>
<div class="flex flex-wrap gap-3"><button @click="showRecoveryCodes" class="rounded-lg border border-slate-700 px-4 py-2 text-sm">View recovery codes</button><button @click="regenerate" class="rounded-lg border border-slate-700 px-4 py-2 text-sm">Regenerate recovery codes</button><button @click="disable" class="rounded-lg border border-rose-900 px-4 py-2 text-sm text-rose-300">Disable 2FA</button></div>
<ul v-if="recoveryCodes.length" class="grid gap-2 rounded-lg bg-slate-950 p-4 font-mono text-sm sm:grid-cols-2"><li v-for="item in recoveryCodes" :key="item">{{ item }}</li></ul>
</div>
<div v-else class="mt-5 space-y-4"><button @click="enable" :disabled="busy" class="rounded-lg bg-amber-400 px-5 py-3 font-semibold text-slate-950">Enable two-factor authentication</button>
<div v-if="qr" class="rounded-xl border border-slate-700 bg-white p-5 text-center text-slate-900"><p class="mb-3 text-sm font-semibold">Scan this QR code with your authenticator app</p><div class="mx-auto max-w-xs" v-html="qr"></div></div>
<form v-if="qr" class="space-y-3" @submit.prevent="confirm"><label for="code" class="block text-sm text-slate-300">Enter the six-digit code to confirm setup</label><input id="code" v-model="code.code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required placeholder="000000" class="w-full max-w-xs rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 tracking-[0.3em]" /><p v-if="code.errors.code" class="text-sm text-rose-400">{{ code.errors.code }}</p><button :disabled="code.processing" class="block rounded-lg bg-amber-400 px-5 py-3 font-semibold text-slate-950">Confirm two-factor authentication</button></form>
</div></div><a href="/dashboard" class="mt-8 inline-block text-sm text-amber-300">Return to dashboard</a>
</section></main>
</template>