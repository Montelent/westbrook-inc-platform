<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
type RecordItem={uuid:string;retention_until:string;legal_hold:boolean;lifecycle_status:string;disposed_at:string|null;organisation:{organisation_code:string;legal_name:string};evidence:{evidence_type:string;description:string};policy:{policy_code:string;title:string}};
defineProps<{summary:{total:number;overdue:number;dueSoon:number;legalHolds:number;archiveRequested:number;archived:number;disposalPending:number;disposed:number};records:RecordItem[]}>();
</script>

<template>
<Head title="Evidence retention governance report"/>
<main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-8">
<header class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs uppercase tracking-widest text-indigo-400">Institutional governance</p><h1 class="text-2xl font-semibold">Evidence retention oversight</h1><p class="text-sm text-slate-500">Membership-scoped lifecycle and retention monitoring.</p></div><div class="flex gap-2"><a href="/investor/evidence-retention/export" class="rounded-lg bg-indigo-700 px-4 py-2 text-sm text-white">Export CSV</a><Link href="/investor/evidence-retention" class="rounded-lg border px-4 py-2 text-sm">Manage records</Link></div></header>
<section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<article v-for="item in [{label:'Total records',value:summary.total},{label:'Overdue retention',value:summary.overdue},{label:'Due within 30 days',value:summary.dueSoon},{label:'Active legal holds',value:summary.legalHolds},{label:'Archive requests',value:summary.archiveRequested},{label:'Archived records',value:summary.archived},{label:'Disposal pending',value:summary.disposalPending},{label:'Disposed records',value:summary.disposed}]" :key="item.label" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-slate-400">{{item.label}}</p><p class="mt-2 text-2xl font-semibold tabular-nums">{{item.value}}</p></article>
</section>
<section class="overflow-x-auto rounded-xl border border-slate-800"><table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-slate-900 text-xs text-slate-400"><tr><th class="p-3">Organisation / evidence</th><th class="p-3">Policy</th><th class="p-3">Retain until</th><th class="p-3">Legal hold</th><th class="p-3">Lifecycle</th><th class="p-3">Disposed at</th></tr></thead><tbody><tr v-for="r in records" :key="r.uuid" class="border-t border-slate-800"><td class="p-3"><p class="font-medium">{{r.organisation.organisation_code}} · {{r.evidence.evidence_type}}</p><p class="text-xs text-slate-500">{{r.evidence.description}}</p></td><td class="p-3">{{r.policy.policy_code}}</td><td class="p-3 tabular-nums">{{r.retention_until}}</td><td class="p-3">{{r.legal_hold?'Yes':'No'}}</td><td class="p-3">{{r.lifecycle_status}}</td><td class="p-3">{{r.disposed_at??'—'}}</td></tr><tr v-if="!records.length"><td colspan="6" class="p-6 text-center text-slate-500">No retention records are available for your approved organisation memberships.</td></tr></tbody></table></section>
<p class="text-xs text-slate-500">This report reflects current application records, not a legal determination or proof of external backup deletion. The export is limited to organisations where you have approved membership.</p>
</main>
</template>
