<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
const form = useForm({ email: '' });
const page = usePage<{ flash: { status?: string } }>();
const submit = () => form.post('/forgot-password');
</script>
<template>
<Head title="Password recovery" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Reset your password</h1>
<p class="mt-2 text-sm text-slate-400">Enter your registered email address. If an eligible account exists, recovery instructions will be sent.</p>
<p v-if="page.props.flash.status" class="mt-4 text-sm text-emerald-300">{{ page.props.flash.status }}</p>
<form class="mt-6 space-y-4" @submit.prevent="submit"><input v-model="form.email" type="email" required placeholder="Email address" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3" /><p v-if="form.errors.email" class="text-sm text-rose-400">{{ form.errors.email }}</p><button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Send recovery link</button></form>
<Link href="/login" class="mt-6 inline-block text-sm text-amber-300">Back to sign in</Link>
</section></main>
</template>