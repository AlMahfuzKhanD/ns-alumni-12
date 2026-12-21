<template>
    <AdminLayout
        title="Pending Membership Applications"
        subtitle="Review, verify batch identity, and activate new alumni accounts."
    >
        <div class="space-y-6">
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <!-- Navigation Back Bar -->
            <div class="flex items-center justify-between">
                <router-link
                    to="/admin/members"
                    class="inline-flex items-center text-xs font-semibold text-text-muted hover:text-primary transition-colors"
                >
                    <ArrowLeft class="w-4 h-4 mr-1.5" />
                    Back to Member Directory
                </router-link>

                <div class="flex items-center space-x-2">
                    <span class="text-xs text-text-muted">Verification Queue:</span>
                    <BaseBadge variant="warning" dot size="sm">
                        {{ total }} Pending Review
                    </BaseBadge>
                </div>
            </div>

            <!-- Empty State -->
            <div
                v-if="!loading && applicants.length === 0"
                class="p-12 text-center bg-white rounded-2xl border border-border-main space-y-3"
            >
                <div class="w-14 h-14 rounded-full bg-emerald-50 text-secondary border border-emerald-200 mx-auto flex items-center justify-center">
                    <CheckCircle2 class="w-8 h-8" />
                </div>
                <h3 class="text-base font-bold text-text-main">All Applications Reviewed!</h3>
                <p class="text-xs text-text-muted max-w-sm mx-auto">
                    There are no alumni applications awaiting verification in the queue.
                </p>
                <router-link to="/admin/members">
                    <BaseButton variant="outline" size="sm" class="mt-2">
                        View Active Directory
                    </BaseButton>
                </router-link>
            </div>

            <!-- Applicant Cards Grid -->
            <div v-else class="space-y-4">
                <div
                    v-for="applicant in applicants"
                    :key="applicant.id"
                    class="bg-white rounded-2xl border border-border-main p-6 shadow-xs hover:border-slate-300 transition-all flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6"
                >
                    <!-- Left: Details -->
                    <div class="flex items-start space-x-4 min-w-0">
                        <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center font-black text-base shrink-0">
                            {{ applicant.name.charAt(0) }}
                        </div>
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-bold text-text-main leading-tight">{{ applicant.name }}</h3>
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-red-50 text-danger border border-red-200">
                                    Blood: {{ applicant.bloodGroup }}
                                </span>
                            </div>

                            <p class="text-xs text-text-muted flex flex-wrap items-center gap-x-4 gap-y-1 pt-1">
                                <span>📱 <strong>{{ applicant.phone }}</strong></span>
                                <span v-if="applicant.email">✉️ {{ applicant.email }}</span>
                                <span>💼 {{ applicant.profession }} ({{ applicant.organization }})</span>
                                <span>📍 {{ applicant.address }}</span>
                            </p>

                            <p class="text-[11px] text-text-muted/80 pt-1">
                                Applied on {{ applicant.appliedAt }}
                            </p>
                        </div>
                    </div>

                    <!-- Right: Decision Actions -->
                    <div class="flex items-center space-x-3 shrink-0 self-end lg:self-center">
                        <BaseButton
                            variant="outline"
                            size="sm"
                            @click="handleReject(applicant)"
                            :disabled="busyId === applicant.id"
                        >
                            <template #icon>
                                <XCircle class="w-4 h-4 text-danger" />
                            </template>
                            Reject
                        </BaseButton>

                        <BaseButton
                            variant="success"
                            size="sm"
                            @click="handleApprove(applicant)"
                            :disabled="busyId === applicant.id"
                        >
                            <template #icon>
                                <CheckCircle class="w-4 h-4" />
                            </template>
                            Verify & Activate Account
                        </BaseButton>
                    </div>
                </div>
            </div>
            <div v-if="lastPage > 1" class="flex items-center justify-end gap-3 text-sm">
                <BaseButton variant="outline" size="sm" :disabled="loading || page <= 1" @click="changePage(page - 1)">Previous</BaseButton>
                <span>Page {{ page }} of {{ lastPage }}</span>
                <BaseButton variant="outline" size="sm" :disabled="loading || page >= lastPage" @click="changePage(page + 1)">Next</BaseButton>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { ref } from 'vue';
import { onMounted } from 'vue';
import axios from 'axios';
import AdminLayout from '@/layouts/AdminLayout.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { ArrowLeft, CheckCircle2, CheckCircle, XCircle } from 'lucide-vue-next';

const applicants = ref([]);
const total = ref(0);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const busyId = ref(null);
const error = ref('');
const message = ref('');

const load = async () => {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get('/api/v1/members/pending', { params: { page: page.value } });
        total.value = data.total;
        lastPage.value = data.last_page;
        if (page.value > lastPage.value) {
            page.value = lastPage.value;
            await load();
            return;
        }
        applicants.value = data.data.map(member => ({
            id: member.id,
            name: member.full_name,
            phone: member.phone,
            email: member.email,
            bloodGroup: member.blood_group || '—',
            profession: member.profession || '—',
            organization: member.organization || '—',
            address: member.address || '—',
            appliedAt: new Date(member.created_at).toLocaleDateString(),
        }));
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not load applications.';
    } finally {
        loading.value = false;
    }
};

const changePage = (nextPage) => {
    page.value = nextPage;
    load();
};

const handleApprove = async (applicant) => {
    if (!confirm(`Approve ${applicant.name} as a member?`)) return;
    busyId.value = applicant.id;
    error.value = '';
    try {
        const { data } = await axios.post(`/api/v1/members/${applicant.id}/approve`);
        message.value = `${applicant.name} activated with code ${data.member_code}.`;
        await load();
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Approval failed.';
    } finally {
        busyId.value = null;
    }
};

const handleReject = async (applicant) => {
    const reason = prompt(`Reason for rejecting ${applicant.name}:`);
    if (!reason?.trim()) return;
    busyId.value = applicant.id;
    error.value = '';
    try {
        await axios.post(`/api/v1/members/${applicant.id}/reject`, { reason: reason.trim() });
        message.value = `${applicant.name}'s application was rejected.`;
        await load();
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Rejection failed.';
    } finally {
        busyId.value = null;
    }
};

onMounted(load);
</script>
