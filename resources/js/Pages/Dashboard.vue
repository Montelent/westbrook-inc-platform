<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
const page = usePage<{ auth: { user: { name: string; email: string; roles: string[]; twoFactorEnabled: boolean } } }>();
const logout = useForm({});
</script>
<template>
<Head title="Dashboard" />
<main class="min-h-screen bg-slate-950 px-6 py-12 text-slate-100"><section class="mx-auto max-w-6xl">
<p class="text-xs font-semibold uppercase tracking-[0.3em] text-amber-300">WESTBROOK INC.</p>
<div class="mt-8 flex flex-wrap items-start justify-between gap-4"><div><h1 class="text-3xl font-semibold">Welcome, {{ page.props.auth.user.name }}</h1><p class="mt-2 text-sm text-slate-400">{{ page.props.auth.user.email }}</p></div><div class="flex items-center gap-3"><Link href="/notifications" class="rounded-lg border border-emerald-800 px-4 py-2 text-sm text-emerald-300">Notifications</Link><form @submit.prevent="logout.post('/logout')"><button class="rounded-lg border border-slate-700 px-4 py-2 text-sm">Sign out</button></form></div></div>
<div class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-6"><h2 class="font-semibold">Your access</h2><p class="mt-2 text-sm text-slate-400">Assigned roles: {{ page.props.auth.user.roles.join(', ') || 'No roles assigned' }}</p><p class="mt-2 text-sm" :class="page.props.auth.user.twoFactorEnabled ? 'text-emerald-300' : 'text-amber-300'">Two-factor authentication: {{ page.props.auth.user.twoFactorEnabled ? 'Enabled' : 'Not enabled' }}</p><Link href="/settings/security" class="mt-4 inline-block text-sm text-amber-300">Manage account security</Link><Link v-if="page.props.auth.user.roles.some(role => ['Investor', 'Management', 'Operations', 'Super Administrator'].includes(role))" href="/investor" class="mt-4 ml-4 inline-block text-sm text-indigo-300">Open investor portal</Link></div>
<p class="mt-8 text-sm text-slate-500">Platform foundation environment. Investment execution and real-money operations are not enabled.</p>
</section></main>
</template>