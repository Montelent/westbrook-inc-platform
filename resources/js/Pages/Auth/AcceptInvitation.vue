<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
const props=defineProps<{invitation:{name:string;email:string};token:string;uuid:string}>();
const form=useForm({token:props.token,password:'',password_confirmation:''});
function submit(){form.post('/invitations/'+props.uuid+'/accept');}
</script>
<template>
<Head title="Accept staff invitation" />
<main class="flex min-h-screen items-center justify-center bg-slate-950 px-5 py-12 text-slate-100"><section class="w-full max-w-lg rounded-2xl border border-slate-800 bg-slate-900 p-8">
<p class="text-xs uppercase tracking-[.3em] text-amber-300">WESTBROOK INC.</p><h1 class="mt-6 text-3xl font-semibold">Accept your invitation</h1><p class="mt-2 text-sm text-slate-400">This invitation is for {{invitation.name}} ({{invitation.email}}).</p>
<form @submit.prevent="submit" class="mt-8 space-y-4"><div><label class="mb-2 block text-sm">Create a strong password</label><input v-model="form.password" type="password" autocomplete="new-password" required minlength="14" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3"><p v-if="form.errors.password" class="mt-1 text-sm text-rose-300">{{form.errors.password}}</p></div><div><label class="mb-2 block text-sm">Confirm password</label><input v-model="form.password_confirmation" type="password" autocomplete="new-password" required class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3"></div><p class="text-xs leading-5 text-slate-500">Use at least 14 characters, including uppercase and lowercase letters, a number and a symbol. The invitation is single-use and expires after 48 hours.</p><button :disabled="form.processing" class="w-full rounded-lg bg-amber-400 px-4 py-3 font-semibold text-slate-950">Activate account</button></form>
</section></main>
</template>
