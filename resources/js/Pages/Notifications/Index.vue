<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';

type NotificationData = {
    event_key: string;
    title: string;
    body: string;
    action_url: string;
    subject_type: string;
    subject_reference: string;
    occurred_at: string;
};
type NotificationRecord = {
    id: string;
    data: NotificationData;
    read_at: string | null;
    created_at: string;
};
defineProps<{ notifications: NotificationRecord[]; unreadCount: number }>();

function markRead(id: string) { router.post('/notifications/' + id + '/read', {}, { preserveScroll: true }); }
function markAllRead() { router.post('/notifications/read-all', {}, { preserveScroll: true }); }
function humanize(value: string) { return value.replaceAll('_', ' '); }
</script>

<template>
    <Head title="Notifications" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-4xl space-y-6">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <Link href="/dashboard" class="text-xs text-emerald-300 hover:underline">← Dashboard</Link>
                    <p class="mt-4 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC.</p>
                    <h1 class="mt-2 text-3xl font-semibold">Notifications</h1>
                    <p class="mt-2 text-sm text-slate-400">Internal workflow updates and review decisions.</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="rounded-full border border-slate-700 px-3 py-1 text-xs text-slate-300">{{ unreadCount }} unread</span>
                    <button v-if="unreadCount > 0" @click="markAllRead" class="rounded border border-emerald-800 px-3 py-2 text-xs text-emerald-300 hover:bg-emerald-950">Mark all read</button>
                </div>
            </header>

            <section class="space-y-3">
                <article v-for="item in notifications" :key="item.id" class="rounded-xl border bg-slate-900 p-4" :class="item.read_at ? 'border-slate-800' : 'border-emerald-800/80'">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold">{{ item.data.title }}</h2><span v-if="!item.read_at" class="rounded-full bg-emerald-950 px-2 py-0.5 text-[10px] text-emerald-300">New</span></div>
                            <p class="mt-2 text-sm text-slate-300">{{ item.data.body }}</p>
                            <p class="mt-2 text-[11px] text-slate-500">{{ humanize(item.data.event_key) }} · {{ item.created_at }}</p>
                        </div>
                        <button v-if="!item.read_at" @click="markRead(item.id)" class="rounded border border-slate-700 px-3 py-1.5 text-xs text-slate-300">Mark read</button>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 pt-3">
                        <p class="text-[11px] text-slate-500">{{ humanize(item.data.subject_type) }} · {{ item.data.subject_reference }}</p>
                        <Link :href="item.data.action_url" class="text-xs text-emerald-300 hover:underline">Open related workspace →</Link>
                    </div>
                </article>
                <div v-if="!notifications.length" class="rounded-xl border border-slate-800 bg-slate-900 p-8 text-center">
                    <h2 class="font-medium">You're all caught up</h2>
                    <p class="mt-2 text-sm text-slate-500">Workflow notifications will appear here when an event requires your attention.</p>
                </div>
            </section>
        </div>
    </main>
</template>
