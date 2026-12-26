<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
const props=defineProps<{invitation:number;token:string;name:string;email:string;expires_at:string}>();
const form=useForm({name:props.name,password:'',password_confirmation:''});
function submit(){form.post('/staff-invitations/'+props.invitation+'/'+props.token);}
</script>
<template>
<Head title="Accept staff invitation" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs font-semibold uppercase tracking-[.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-8 text-2xl font-semibold">Create your staff account</h1><p class="mt-2 text-sm text-slate-400">Invitation for {{email}}. Your account will remain pending until separately activated by an administrator.</p>
<form class="mt-6 space-y-4" @submit.prevent="submit"><input v-model="form.name" required maxlength="255" autocomplete="name" placeholder="Full name" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3"><input :value="email" disabled class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 text-slate-500"><input v-model="form.password" type="password" required autocomplete="new-password" placeholder="Password (minimum 14 characters)" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3"><input v-model="form.password_confirmation" type="password" required autocomplete="new-password" placeholder="Confirm password" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3"><p v-for="(error,key) in form.errors" :key="key" class="text-sm text-rose-400">{{error}}</p><button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Accept invitation</button></form>
<p class="mt-5 text-xs text-slate-500">This single-use invitation expires {{new Date(expires_at).toLocaleString()}}.</p>
</section></main>
</template>
