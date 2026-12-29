<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post('/login');
</script>
<template>
<Head title="Secure sign in" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100">
<section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-2xl">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p>
<h1 class="mt-8 text-3xl font-semibold">Secure sign in</h1><p class="mt-2 text-sm text-slate-400">Authorized account holders only.</p>
<form class="mt-8 space-y-5" @submit.prevent="submit">
<div><label for="email" class="mb-2 block text-sm text-slate-300">Email address</label><input id="email" v-model="form.email" type="email" autocomplete="username" required autofocus class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-amber-400" /><p v-if="form.errors.email" class="mt-1 text-sm text-rose-400">{{ form.errors.email }}</p></div>
<div><label for="password" class="mb-2 block text-sm text-slate-300">Password</label><input id="password" v-model="form.password" type="password" autocomplete="current-password" required class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-amber-400" /><p v-if="form.errors.password" class="mt-1 text-sm text-rose-400">{{ form.errors.password }}</p></div>
<label class="flex items-center gap-2 text-sm text-slate-400"><input v-model="form.remember" type="checkbox" class="rounded border-slate-600 bg-slate-950" /> Remember this device</label>
<button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950 disabled:opacity-60">{{ form.processing ? 'Signing in…' : 'Sign in securely' }}</button>
</form>
<div class="mt-6 text-sm"><Link href="/forgot-password" class="text-amber-300 hover:text-amber-200">Forgot your password?</Link></div>
<p class="mt-8 border-t border-slate-800 pt-5 text-xs leading-5 text-slate-500">Access is provisioned by WESTBROOK INC. administrators. Public account registration is disabled.</p>
</section></main>
</template>