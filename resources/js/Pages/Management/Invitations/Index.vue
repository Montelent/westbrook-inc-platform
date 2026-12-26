<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
type RoleRow = {id:number;name:string;slug:string};
type InvitationRow = {id:number;name:string;email:string;role_ids:number[];status:string;reason:string;review_note:string|null;requester:{name:string};reviewer?:{name:string}|null;expires_at:string|null;created_at:string};
const props=defineProps<{invitations:InvitationRow[];roles:RoleRow[]}>();
const form=useForm({name:'',email:'',role_ids:[] as number[],reason:''});
const reviewForm=useForm({decision:'approve',review_note:''});
function submit(){form.post('/management/admin/invitations',{onSuccess:()=>form.reset()});}
function review(id:number){reviewForm.post('/management/admin/invitations/'+id+'/review',{preserveScroll:true,onSuccess:()=>reviewForm.reset()});}
</script>
<template>
<Head title="Staff invitations" />
<main class="min-h-screen bg-slate-950 px-5 py-10 text-slate-100"><section class="mx-auto max-w-6xl">
<header class="flex flex-wrap items-center justify-between gap-4"><div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / CONTROL CENTRE</p><h1 class="mt-2 text-3xl font-semibold">Staff invitations</h1><p class="mt-2 text-sm text-slate-400">Every invitation and proposed role assignment requires independent approval.</p></div><Link href="/management/admin/users" class="text-sm text-amber-300">Back to users</Link></header>
<section class="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Request a staff invitation</h2><form @submit.prevent="submit" class="mt-4 grid gap-3 md:grid-cols-2">
<input v-model="form.name" required maxlength="255" placeholder="Invitee full name" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
<input v-model="form.email" type="email" required maxlength="254" placeholder="Work email address" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
<div class="grid gap-2 md:col-span-2"><p class="text-sm text-slate-400">Proposed roles (super-administrator is never available through invitations)</p><label v-for="role in roles" :key="role.id" class="flex gap-2 text-sm"><input v-model="form.role_ids" type="checkbox" :value="role.id" :disabled="role.slug==='super-admin'">{{role.name}}</label></div>
<textarea v-model="form.reason" required minlength="12" maxlength="500" placeholder="Business reason for access (at least 12 characters)" class="min-h-24 rounded-lg border border-slate-700 bg-slate-950 p-3 md:col-span-2"/>
<p v-for="(error,key) in form.errors" :key="key" class="text-sm text-rose-300 md:col-span-2">{{error}}</p>
<button :disabled="form.processing" class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-950 md:col-span-2">Submit invitation for approval</button></form></section>
<h2 class="mt-10 text-xl font-semibold">Invitation register</h2><div class="mt-4 space-y-3"><article v-for="item in invitations" :key="item.id" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><div class="flex flex-wrap justify-between gap-2"><div><strong>{{item.name}}</strong><p class="text-sm text-slate-400">{{item.email}}</p></div><span class="text-xs uppercase tracking-wide text-amber-300">{{item.status.replaceAll('_',' ')}}</span></div><p class="mt-2 text-sm text-slate-300">Requested by {{item.requester.name}} · Roles: {{roles.filter(r=>item.role_ids.includes(r.id)).map(r=>r.slug).join(', ')}}</p><p class="mt-1 text-sm text-slate-400">{{item.reason}}</p><p v-if="item.expires_at" class="mt-1 text-xs text-slate-500">Expires {{new Date(item.expires_at).toLocaleString()}}</p><form v-if="item.status==='pending_review'" @submit.prevent="review(item.id)" class="mt-3 flex flex-wrap gap-2"><select v-model="reviewForm.decision" class="rounded border border-slate-700 bg-slate-950 p-2"><option value="approve">Approve and send invitation</option><option value="reject">Reject</option></select><input v-model="reviewForm.review_note" required minlength="8" maxlength="500" placeholder="Independent review rationale" class="min-w-64 flex-1 rounded border border-slate-700 bg-slate-950 p-2"><button :disabled="reviewForm.processing" class="rounded bg-amber-400 px-3 py-2 text-slate-950">Record decision</button></form><p v-if="item.review_note" class="mt-2 text-xs text-slate-500">Reviewer: {{item.reviewer?.name??'Unavailable'}} · {{item.review_note}}</p></article><p v-if="!invitations.length" class="text-sm text-slate-500">No staff invitations yet.</p></div>
</section></main>
</template>
