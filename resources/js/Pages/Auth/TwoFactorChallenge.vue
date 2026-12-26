<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
const recovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
const submit = () => form.post('/two-factor-challenge');
</script>
<template>
<Head title="Two-factor authentication" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Verify it's you</h1>
<p class="mt-2 text-sm text-slate-400">{{ recovery ? 'Enter one of your unused recovery codes.' : 'Enter the six-digit code from your authenticator app.' }}</p>
<form class="mt-6 space-y-4" @submit.prevent="submit">
<input v-if="!recovery" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-4 text-center text-2xl tracking-[0.5em]" />
<input v-else v-model="form.recovery_code" autocomplete="one-time-code" placeholder="Recovery code" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" />
<p v-if="form.errors.code || form.errors.recovery_code" class="text-sm text-rose-400">{{ form.errors.code || form.errors.recovery_code }}</p>
<button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Verify and continue</button>
</form>
<button @click="recovery = !recovery; form.reset()" class="mt-5 text-sm text-amber-300">{{ recovery ? 'Use authenticator code' : 'Use a recovery code' }}</button>
</section></main>
</template>