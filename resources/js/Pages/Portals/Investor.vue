<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';

type InvestorProfile = {
    uuid: string;
    investor_code: string;
    investor_type: 'individual' | 'institutional';
    legal_name: string;
    organisation_name: string | null;
    country_code: string;
    contact_phone: string;
    status: 'draft' | 'in_review' | 'approved' | 'rejected' | 'suspended';
    review_note: string | null;
    suspension_reason: string | null;
    user?: { id: number; name: string; email: string };
    reviewer?: { id: number; name: string } | null;
};

const props = defineProps<{
    profile: InvestorProfile | null;
    managementProfiles: { data: InvestorProfile[]; links: Array<{ url: string | null; label: string; active: boolean }> } | null;
    permissions: { create: boolean; submit: boolean; managementRead: boolean; review: boolean; suspend: boolean };
}>();

const form = useForm({
    investor_type: props.profile?.investor_type ?? 'individual',
    legal_name: props.profile?.legal_name ?? '',
    organisation_name: props.profile?.organisation_name ?? '',
    country_code: props.profile?.country_code ?? '',
    contact_phone: props.profile?.contact_phone ?? '',
    note: '',
});

watch(() => props.profile, (profile) => {
    if (!profile) return;
    form.investor_type = profile.investor_type;
    form.legal_name = profile.legal_name;
    form.organisation_name = profile.organisation_name ?? '';
    form.country_code = profile.country_code;
    form.contact_phone = profile.contact_phone;
}, { deep: true });

const reviewNotes = reactive<Record<string, string>>({});
const suspensionReasons = reactive<Record<string, string>>({});

function saveProfile() {
    if (!props.profile) {
        form.post('/investor/profile');
        return;
    }
    form.put('/investor/profile/' + props.profile.uuid);
}

function submitProfile() {
    if (props.profile) router.post('/investor/profile/' + props.profile.uuid + '/submit');
}

function review(profile: InvestorProfile, decision: 'approve' | 'reject') {
    router.post('/investor/management/profiles/' + profile.uuid + '/review', {
        decision,
        note: reviewNotes[profile.uuid] ?? '',
    });
}

function suspend(profile: InvestorProfile) {
    router.post('/investor/management/profiles/' + profile.uuid + '/suspend', {
        reason: suspensionReasons[profile.uuid] ?? '',
    });
}

const statusLabel: Record<InvestorProfile['status'], string> = {
    draft: 'Draft',
    in_review: 'Awaiting review',
    approved: 'Approved',
    rejected: 'Revision required',
    suspended: 'Suspended',
};
</script>

<template>
    <Head title="Investor portal" />
    <main class="min-h-screen bg-slate-950 px-4 py-8 text-slate-100 sm:px-8">
        <div class="mx-auto max-w-6xl space-y-8">
            <header>
                <p class="text-sm font-medium uppercase tracking-[0.2em] text-indigo-300">WESTBROOK INC.</p>
                <h1 class="mt-2 text-3xl font-semibold">Investor portal</h1>
                <div class="mt-3 flex flex-wrap gap-4"><a href="/notifications" class="inline-flex text-xs text-emerald-300 hover:underline">Open notifications →</a><a href="/investor/organisations" class="inline-flex text-xs text-cyan-300 hover:underline">Institutional organisation accounts →</a></div>
                <p class="mt-2 max-w-2xl text-sm text-slate-400">Manage your investor profile and review its internal account status. Profile approval is not a KYC or investment-eligibility determination.</p>
            </header>

            <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-7">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-xl font-semibold">My investor profile</h2>
                        <p class="mt-1 text-sm text-slate-400">Only you and specifically authorised staff can access this profile.</p>
                    </div>
                    <span v-if="profile" class="rounded-full bg-slate-800 px-3 py-1 text-xs font-semibold text-slate-200">{{ statusLabel[profile.status] }}</span>
                </div>

                <div v-if="profile" class="mt-4 text-sm text-slate-400">
                    Investor reference: <span class="font-mono text-slate-200">{{ profile.investor_code }}</span>
                    <p class="mt-2">Name: <span class="text-slate-200">{{ profile.legal_name }}</span> · Type: <span class="text-slate-200">{{ profile.investor_type }}</span></p>
                    <p v-if="profile.organisation_name" class="mt-1">Organisation: <span class="text-slate-200">{{ profile.organisation_name }}</span></p>
                    <p class="mt-1">Country: <span class="text-slate-200">{{ profile.country_code }}</span> · Contact: <span class="text-slate-200">{{ profile.contact_phone }}</span></p>
                    <p v-if="profile.review_note" class="mt-2">Review note: <span class="text-slate-200">{{ profile.review_note }}</span></p>
                    <p v-if="profile.suspension_reason" class="mt-2">Suspension reason: <span class="text-slate-200">{{ profile.suspension_reason }}</span></p>
                </div>

                <form v-if="permissions.create && (!profile || profile.status === 'draft' || profile.status === 'rejected')" class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="saveProfile">
                    <label class="space-y-1 text-sm"><span class="text-slate-300">Investor type</span>
                        <select v-model="form.investor_type" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2">
                            <option value="individual">Individual</option><option value="institutional">Institutional</option>
                        </select>
                    </label>
                    <label class="space-y-1 text-sm"><span class="text-slate-300">Legal name</span>
                        <input v-model="form.legal_name" required maxlength="180" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    </label>
                    <label v-if="form.investor_type === 'institutional'" class="space-y-1 text-sm"><span class="text-slate-300">Organisation name</span>
                        <input v-model="form.organisation_name" required maxlength="180" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    </label>
                    <label class="space-y-1 text-sm"><span class="text-slate-300">Country code (ISO 3166-1 alpha-2)</span>
                        <input v-model="form.country_code" required minlength="2" maxlength="2" placeholder="NG" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 uppercase" />
                    </label>
                    <label class="space-y-1 text-sm"><span class="text-slate-300">Contact phone</span>
                        <input v-model="form.contact_phone" required minlength="7" maxlength="32" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2" />
                    </label>
                    <label v-if="profile" class="space-y-1 text-sm sm:col-span-2"><span class="text-slate-300">Reason for update (minimum 8 characters)</span>
                        <textarea v-model="form.note" required minlength="8" maxlength="500" rows="2" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></textarea>
                    </label>
                    <div class="flex flex-wrap gap-3 sm:col-span-2">
                        <button :disabled="form.processing" class="rounded-lg bg-indigo-500 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ profile ? 'Save profile draft' : 'Create profile draft' }}</button>
                        <button v-if="profile && profile.status === 'draft' && permissions.submit" type="button" :disabled="form.processing" @click="submitProfile" class="rounded-lg border border-indigo-400 px-4 py-2 text-sm font-semibold text-indigo-200 disabled:opacity-50">Submit for review</button>
                    </div>
                    <p v-if="form.errors.legal_name || form.errors.note" class="text-sm text-rose-300 sm:col-span-2">{{ form.errors.legal_name || form.errors.note }}</p>
                </form>

                <div v-else-if="!profile" class="mt-5 text-sm text-slate-400">An investor profile has not been created for this account.</div>
                <div v-else-if="profile.status === 'in_review'" class="mt-5 text-sm text-amber-300">Your profile is awaiting independent management review. Submitted details cannot be edited.</div>
                <div v-else-if="profile.status === 'approved'" class="mt-5 text-sm text-emerald-300">Your profile is approved. Portfolio, funding and investment functions are not enabled by this step.</div>
                <div v-else-if="profile.status === 'suspended'" class="mt-5 text-sm text-rose-300">Your investor profile is suspended. Contact authorised management for clarification.</div>
            </section>

            <section v-if="permissions.managementRead && managementProfiles" class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-7">
                <h2 class="text-xl font-semibold">Investor account review</h2>
                <p class="mt-1 text-sm text-slate-400">Restricted management register. Review decisions require a reason and cannot be made by the profile owner.</p>
                <div class="mt-5 space-y-4">
                    <article v-for="item in managementProfiles.data" :key="item.uuid" class="rounded-xl border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold">{{ item.legal_name }}</h3>
                                <p class="mt-1 text-xs text-slate-400">{{ item.investor_code }} · {{ item.user?.email }} · {{ item.country_code }} · {{ item.investor_type }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ item.organisation_name || item.contact_phone }}</p>
                            </div>
                            <span class="rounded-full bg-slate-800 px-3 py-1 text-xs">{{ statusLabel[item.status] }}</span>
                        </div>
                        <div v-if="permissions.review && item.status === 'in_review'" class="mt-4 space-y-3">
                            <textarea v-model="reviewNotes[item.uuid]" rows="2" minlength="8" placeholder="Independent review rationale (minimum 8 characters)" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm"></textarea>
                            <div class="flex flex-wrap gap-2">
                                <button @click="review(item, 'approve')" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold">Approve profile</button>
                                <button @click="review(item, 'reject')" class="rounded-lg bg-rose-800 px-3 py-2 text-sm font-semibold">Request revision</button>
                            </div>
                        </div>
                        <div v-if="permissions.suspend && item.status === 'approved'" class="mt-4 space-y-3">
                            <textarea v-model="suspensionReasons[item.uuid]" rows="2" minlength="8" placeholder="Suspension reason (minimum 8 characters)" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm"></textarea>
                            <button @click="suspend(item)" class="rounded-lg border border-rose-700 px-3 py-2 text-sm font-semibold text-rose-300">Suspend profile</button>
                        </div>
                    </article>
                    <p v-if="managementProfiles.data.length === 0" class="text-sm text-slate-400">No investor profiles found.</p>
                </div>
                <nav v-if="managementProfiles.links.length > 3" class="mt-5 flex flex-wrap gap-2">
                    <button v-for="link in managementProfiles.links" :key="link.label" :disabled="!link.url" @click="link.url && router.get(link.url)" class="rounded-md border border-slate-700 px-3 py-1 text-xs disabled:opacity-40" :class="{ 'bg-indigo-600': link.active }" v-html="link.label"></button>
                </nav>
            </section>
        </div>
    </main>
</template>
