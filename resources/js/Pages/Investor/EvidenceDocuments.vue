<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Organisation = { uuid:string; organisation_code:string; legal_name:string };
type Evidence = { uuid:string; evidence_type:string; description:string; status:string; organisation:Organisation };
type AccessLog = { uuid:string; action:string; ip_address:string|null; created_at:string; actor:{name:string}; document:{uuid:string;original_filename:string} };
type Document = { uuid:string; version:number; original_filename:string; detected_mime:string; size_bytes:number; content_sha256:string; scan_status:string; document_status:string; scan_method:string|null; scan_reference:string|null; uploaded_at?:string; created_at:string; organisation:Organisation; evidence:Evidence; uploader:{name:string}; reviewer?:{name:string}|null };
const props=defineProps<{documents:Document[];evidence:Evidence[];pendingReviews:Document[];accessHistory:AccessLog[];canUpload:boolean;canReview:boolean}>();
const files=reactive<Record<string,File|null>>({});
const review=reactive<Record<string,{decision:string;scan_method:string;scan_reference:string;note:string}>>({});
for (const item of props.pendingReviews) review[item.uuid]={decision:'',scan_method:'',scan_reference:'',note:''};
function setFile(uuid:string,event:Event) {
    const target=event.target as HTMLInputElement;
    files[uuid]=target.files?.[0]??null;
}
function upload(uuid:string) {
    const document=files[uuid];
    if(!document) return;
    router.post('/investor/evidence/'+uuid+'/documents',{document},{forceFormData:true,preserveScroll:true,onSuccess:()=>{files[uuid]=null;}});
}
function submitReview(item:Document,decision:'clean'|'infected'|'review_required') {
    const data=review[item.uuid]??{decision:'',scan_method:'',scan_reference:'',note:''};
    if(data.note.trim().length<8) return;
    if(decision==='clean' && (!data.scan_method.trim()||!data.scan_reference.trim())) return;
    router.post('/investor/management/evidence-documents/'+item.uuid+'/review',{decision,scan_method:data.scan_method,scan_reference:data.scan_reference,note:data.note},{preserveScroll:true});
}
function bytes(value:number):string {
    if(value<1024) return value+' B';
    if(value<1048576) return (value/1024).toFixed(1)+' KB';
    return (value/1048576).toFixed(1)+' MB';
}
</script>

<template>
<Head title="Secure evidence documents"/>
<main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8"><div class="mx-auto max-w-6xl space-y-8">
<header><a href="/investor/organisation-evidence" class="text-sm text-cyan-300">← Organisation evidence register</a><h1 class="mt-4 text-3xl font-semibold">Secure evidence documents</h1><p class="mt-2 max-w-3xl text-sm text-slate-400">Private document versions, quarantine review and audited access. Files remain unavailable for download until an automated scanner reports clean and an independent reviewer records the release decision.</p><p class="mt-2 text-xs text-amber-300">Accepted formats: PDF, JPEG and PNG · Maximum 10 MB per file · Private storage only.</p></header>
<section v-if="canUpload" class="space-y-3"><h2 class="text-xl font-semibold">Upload evidence documents</h2><article v-for="e in evidence" :key="e.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><p class="text-xs text-cyan-300">{{e.organisation.organisation_code}} · {{e.evidence_type}} · {{e.status}}</p><h3 class="font-semibold">{{e.description}}</h3><div class="mt-3 flex flex-wrap items-center gap-3"><input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" @change="setFile(e.uuid,$event)" class="max-w-full text-xs text-slate-300"/><button @click="upload(e.uuid)" :disabled="!files[e.uuid]" class="rounded bg-indigo-700 px-3 py-2 text-xs disabled:opacity-40">Upload to private quarantine</button><span v-if="files[e.uuid]" class="text-xs text-slate-400">{{files[e.uuid]?.name}} · {{bytes(files[e.uuid]?.size??0)}}</span></div></article><p v-if="!evidence.length" class="text-sm text-slate-500">No evidence records are available for document attachment.</p></section>
<section class="space-y-3"><h2 class="text-xl font-semibold">Document register</h2><article v-for="d in documents" :key="d.uuid" class="rounded-xl border border-slate-800 bg-slate-900 p-4"><div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs text-cyan-300">{{d.organisation.organisation_code}} · {{d.evidence.evidence_type}} · Version {{d.version}}</p><h3 class="mt-1 font-semibold">{{d.original_filename}}</h3><p class="mt-1 text-xs text-slate-400">{{d.evidence.description}} · {{bytes(d.size_bytes)}} · {{d.detected_mime}}</p><p class="mt-1 break-all text-xs text-slate-500">SHA-256: {{d.content_sha256}}</p><p class="mt-2 text-xs">Human review: {{d.scan_status}} · Automated malware scan: {{d.malware_scan_status}} · Availability: {{d.document_status}}</p><p v-if="d.scanner_provider" class="text-xs text-slate-500">Scanner: {{d.scanner_provider}} · Ref: {{d.scanner_reference??'not supplied'}} · {{d.malware_scan_message}}</p><p v-if="d.scan_method" class="text-xs text-slate-500">Independent review provenance: {{d.scan_method}} / {{d.scan_reference}}</p><p class="text-xs text-slate-500">Uploaded by {{d.uploader?.name}} · {{d.created_at}}</p></div><a v-if="d.scan_status==='clean' && d.document_status==='available' && d.evidence.status==='accepted'" :href="'/investor/evidence-documents/'+d.uuid+'/download'" class="rounded border border-cyan-800 px-3 py-2 text-xs text-cyan-300">Download securely</a><span v-else class="rounded border border-amber-900 px-3 py-2 text-xs text-amber-300">Quarantined / unavailable</span></div></article><p v-if="!documents.length" class="text-sm text-slate-500">No private evidence documents have been uploaded.</p></section>
<section v-if="canUpload" class="space-y-3"><h2 class="text-xl font-semibold">Document access history</h2><article v-for="entry in accessHistory" :key="entry.uuid" class="flex flex-wrap justify-between gap-2 rounded-lg border border-slate-800 bg-slate-900 p-3 text-xs"><span>{{entry.created_at}} · {{entry.actor?.name}} · {{entry.action}} · {{entry.document?.original_filename}}</span><span class="text-slate-500">{{entry.ip_address??'IP unavailable'}}</span></article><p v-if="!accessHistory.length" class="text-sm text-slate-500">No document upload or download events recorded yet.</p></section>
<section v-if="canReview" class="space-y-4"><h2 class="text-xl font-semibold">Independent quarantine review</h2><article v-for="d in pendingReviews" :key="d.uuid" class="rounded-xl border border-amber-900/60 bg-slate-900 p-4"><p class="text-xs text-amber-300">{{d.organisation.organisation_code}} · {{d.evidence.description}} · Version {{d.version}}</p><h3 class="font-semibold">{{d.original_filename}}</h3><p class="mt-1 break-all text-xs text-slate-500">SHA-256: {{d.content_sha256}}</p><div class="mt-3 grid gap-2 sm:grid-cols-2"><input v-model="review[d.uuid].scan_method" placeholder="External scanner / method" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"/><input v-model="review[d.uuid].scan_reference" placeholder="Scan report / reference ID" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs"/><textarea v-model="review[d.uuid].note" placeholder="Independent review rationale (8+ characters)" class="rounded border border-slate-700 bg-slate-950 p-2 text-xs sm:col-span-2"/></div><div class="mt-3 flex flex-wrap gap-2"><button @click="submitReview(d,'clean')" class="rounded bg-emerald-700 px-3 py-2 text-xs">Record clean scan and release</button><button @click="submitReview(d,'infected')" class="rounded bg-rose-800 px-3 py-2 text-xs">Mark infected</button><button @click="submitReview(d,'review_required')" class="rounded bg-amber-800 px-3 py-2 text-xs">Keep quarantined</button></div></article><p v-if="!pendingReviews.length" class="text-sm text-slate-500">No documents are awaiting quarantine review.</p></section>
</div></main>
</template>
