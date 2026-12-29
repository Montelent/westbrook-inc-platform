<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
const form = useForm({ password: '' });
const submit = () => form.post('/user/confirm-password');
</script>
<template>
<Head title="Confirm your password" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Confirm your password</h1>
<p class="mt-2 text-sm text-slate-400">Confirm your password before changing sensitive account security settings.</p>
<form class="mt-6 space-y-4" @submit.prevent="submit"><input v-model="form.password" type="password" required autocomplete="current-password" placeholder="Current password" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" /><p v-if="form.errors.password" class="text-sm text-rose-400">{{ form.errors.password }}</p><button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Confirm</button></form>
</section></main>
</template>