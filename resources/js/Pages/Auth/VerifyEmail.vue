<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
const form = useForm({});
const page = usePage<{ flash: { status?: string } }>();
const resend = () => form.post('/email/verification-notification');
const logout = () => form.post('/logout');
</script>
<template>
<Head title="Verify your email" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Verify your email address</h1>
<p class="mt-3 text-sm leading-6 text-slate-400">Please use the verification link sent to your registered email address before accessing the platform.</p>
<p v-if="page.props.flash.status === 'verification-link-sent'" class="mt-4 text-sm text-emerald-300">A fresh verification link has been sent.</p>
<button :disabled="form.processing" @click="resend" class="mt-6 w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Resend verification email</button>
<button @click="logout" class="mt-4 w-full rounded-lg border border-slate-700 px-4 py-3 text-sm text-slate-300">Sign out</button>
</section></main>
</template>