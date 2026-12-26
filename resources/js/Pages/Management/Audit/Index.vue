<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
type AuditRow = {id:number;event:string;reason:string|null;occurred_at:string;ip_address:string|null;actor?:{name:string;email:string}|null;subject?:{name:string;email:string}|null;before_state:Record<string,unknown>|null;after_state:Record<string,unknown>|null};
const props=defineProps<{logs:{data:AuditRow[];links:{url:string|null;label:string;active:boolean}[]};filters:{event?:string;subject?:string}}>();
const event=ref(props.filters.event??'');
const subject=ref(props.filters.subject??'');
function filter(){router.get('/management/admin/audit',{event:event.value,subject:subject.value},{preserveState:true,replace:true});}
</script>
<template>
<Head title="Audit trail" />
<main class="min-h-screen bg-slate-950 px-5 py-10 text-slate-100"><section class="mx-auto max-w-7xl">
<div class="flex flex-wrap justify-between gap-4"><div><p class="text-xs uppercase tracking-[.25em] text-amber-300">WESTBROOK INC. / CONTROL CENTRE</p><h1 class="mt-2 text-3xl font-semibold">Audit trail</h1><p class="mt-2 text-sm text-slate-400">Append-only application records for account-governance activity.</p></div><Link href="/dashboard" class="text-sm text-amber-300">Back to dashboard</Link></div>
<form @submit.prevent="filter" class="mt-8 flex flex-wrap gap-3"><input v-model="event" placeholder="Filter by event" class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2"><input v-model="subject" placeholder="Subject name or email" class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2"><button class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-950">Filter</button></form>
<div class="mt-5 space-y-3"><article v-for="log in logs.data" :key="log.id" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><div class="flex flex-wrap justify-between gap-2"><strong>{{log.event}}</strong><time class="text-xs text-slate-400">{{new Date(log.occurred_at).toLocaleString()}}</time></div><p class="mt-2 text-sm text-slate-300">Actor: {{log.actor?.name??'System'}} · Subject: {{log.subject?.name??(log.event.startsWith('staff_invitation.')?'Staff invitation':'Deleted account')}}</p><p v-if="log.reason" class="mt-1 text-sm text-slate-400">Reason: {{log.reason}}</p><p v-if="log.ip_address" class="mt-1 text-xs text-slate-500">Request IP: {{log.ip_address}}</p><details v-if="log.before_state||log.after_state" class="mt-3 text-xs"><summary class="cursor-pointer text-amber-300">Account metadata change</summary><pre class="mt-2 overflow-auto rounded bg-slate-950 p-3">Before: {{JSON.stringify(log.before_state,null,2)}}
After: {{JSON.stringify(log.after_state,null,2)}}</pre></details></article></div>
<div class="mt-4 flex gap-2"><Link v-for="link in logs.links" :key="link.label" :href="link.url||'#'" v-html="link.label" class="rounded border border-slate-700 px-3 py-1 text-xs" :class="link.active?'bg-amber-400 text-slate-950':''" /></div>
</section></main>
</template>
