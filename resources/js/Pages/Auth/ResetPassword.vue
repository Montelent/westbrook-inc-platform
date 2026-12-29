<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
const props = defineProps<{ email: string; token: string }>();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post('/reset-password');
</script>
<template>
<Head title="Choose a new password" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Choose a new password</h1>
<form class="mt-6 space-y-4" @submit.prevent="submit">
<input v-model="form.email" type="email" required autocomplete="email" placeholder="Email address" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" />
<input v-model="form.password" type="password" required autocomplete="new-password" placeholder="New password" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" />
<input v-model="form.password_confirmation" type="password" required autocomplete="new-password" placeholder="Confirm new password" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" />
<p v-for="(error, key) in form.errors" :key="key" class="text-sm text-rose-400">{{ error }}</p>
<button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Update password</button>
</form><Link href="/login" class="mt-6 inline-block text-sm text-amber-300">Back to sign in</Link>
</section></main>
</template>