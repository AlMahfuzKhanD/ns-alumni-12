<template>
    <AdminLayout title="Alumni Member Directory" subtitle="Search members and review their current membership status.">
        <div class="space-y-6">
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="text-sm font-bold">{{ total }} members</span>
                    <router-link v-if="auth.hasPermission('approve-members')" to="/admin/members/pending" class="rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                        {{ pendingCount }} pending approvals
                    </router-link>
                </div>
                <div class="flex gap-2">
                    <BaseButton v-if="auth.hasPermission('export-members')" variant="outline" size="sm" @click="exportMembers">Export CSV</BaseButton>
                    <BaseButton v-if="auth.hasPermission('create-members')" variant="primary" size="sm" @click="isAddModalOpen = true">+ Add Member</BaseButton>
                </div>
            </div>

            <BaseCard no-padding>
                <BaseTable col-span="7">
                    <template #toolbar>
                        <div class="flex w-full flex-wrap gap-2">
                            <BaseInput v-model="searchQuery" placeholder="Search name, code, phone" class="min-w-56 flex-1" />
                            <BaseInput v-model="selectedBatchYear" type="number" placeholder="Batch year" class="w-32" />
                            <BaseInput v-model="selectedProfession" placeholder="Profession" class="w-40" />
                            <select v-model="selectedBloodGroup" class="rounded-xl border border-border-main bg-white px-3 text-xs">
                                <option value="">All blood groups</option>
                                <option v-for="group in bloodGroups" :key="group" :value="group">{{ group }}</option>
                            </select>
                            <select v-model="selectedStatus" class="rounded-xl border border-border-main bg-white px-3 text-xs">
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="pending">Pending</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>
                    </template>
                    <template #head>
                        <th class="px-5 py-3">Member code</th>
                        <th class="px-5 py-3">Name</th>
                        <th class="px-5 py-3">Batch</th>
                        <th class="px-5 py-3">Blood</th>
                        <th class="px-5 py-3">Phone</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Details</th>
                    </template>
                    <template #body>
                        <tr v-for="member in members" :key="member.id" class="text-xs hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono font-bold text-primary">{{ member.member_code || 'Pending' }}</td>
                            <td class="px-5 py-3">
                                <p class="font-bold">{{ member.full_name }}</p>
                                <p class="text-text-muted">{{ member.profession || '—' }} {{ member.organization ? `· ${member.organization}` : '' }}</p>
                            </td>
                            <td class="px-5 py-3">{{ member.batch_year }}</td>
                            <td class="px-5 py-3">{{ member.blood_group || '—' }}</td>
                            <td class="px-5 py-3">{{ member.phone }}</td>
                            <td class="px-5 py-3"><BaseBadge :variant="member.membership_status === 'active' ? 'secondary' : 'warning'" size="sm">{{ member.membership_status }}</BaseBadge></td>
                            <td class="px-5 py-3 text-right"><router-link :to="`/admin/members/${member.id}`" class="font-semibold text-primary hover:underline">View</router-link></td>
                        </tr>
                        <tr v-if="!loading && members.length === 0"><td colspan="7" class="p-10 text-center text-text-muted">No members found.</td></tr>
                        <tr v-if="loading"><td colspan="7" class="p-10 text-center text-text-muted">Loading members…</td></tr>
                    </template>
                    <template #pagination>
                        <span class="text-xs text-text-muted">Page {{ page }} of {{ lastPage }}</span>
                        <div class="flex gap-2">
                            <BaseButton variant="outline" size="sm" :disabled="page <= 1" @click="page--">Previous</BaseButton>
                            <BaseButton variant="outline" size="sm" :disabled="page >= lastPage" @click="page++">Next</BaseButton>
                        </div>
                    </template>
                </BaseTable>
            </BaseCard>

            <BaseModal v-model="isAddModalOpen" title="Add member" subtitle="Create an active member account" max-width="md">
                <div class="space-y-3">
                    <BaseInput v-model="form.full_name" label="Full name" required />
                    <BaseInput v-model="form.phone" label="Phone" required />
                    <BaseInput v-model="form.email" label="Email (optional)" type="email" />
                    <BaseInput v-model="form.batch_year" label="Batch year" type="number" required />
                    <BaseInput v-model="form.address" label="Address" required />
                    <BaseSelect v-model="form.blood_group" label="Blood group" placeholder="Optional" :options="bloodGroups" />
                    <BaseInput v-model="form.profession" label="Profession (optional)" />
                    <BaseInput v-model="form.organization" label="Organization (optional)" />
                    <BaseInput v-model="form.password" label="Initial password" type="password" help-text="At least 8 characters with uppercase, lowercase, number, and symbol. Share securely." required />
                    <BaseInput v-model="form.password_confirmation" label="Confirm password" type="password" required />
                    <p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p>
                </div>
                <template #footer="{ close }">
                    <BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton>
                    <BaseButton variant="primary" size="sm" :loading="saving" @click="createMember(close)">Create member</BaseButton>
                </template>
            </BaseModal>
        </div>
    </AdminLayout>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import axios from 'axios';
import AdminLayout from '@/layouts/AdminLayout.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseTable from '@/components/ui/BaseTable.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { useAuthStore } from '@/stores/authStore';

const auth = useAuthStore();
const bloodGroups = ['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'];
const members = ref([]);
const total = ref(0);
const pendingCount = ref(0);
const page = ref(1);
const lastPage = ref(1);
const searchQuery = ref('');
const selectedBloodGroup = ref('');
const selectedBatchYear = ref('');
const selectedProfession = ref('');
const selectedStatus = ref('');
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const formError = ref('');
const message = ref('');
const isAddModalOpen = ref(false);
const emptyForm = () => ({ full_name: '', phone: '', email: '', batch_year: '2012', address: '', blood_group: '', profession: '', organization: '', password: '', password_confirmation: '' });
const form = ref(emptyForm());
let debounce;

const loadMembers = async () => {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get('/api/v1/members', { params: {
            page: page.value, search: searchQuery.value || undefined,
            blood_group: selectedBloodGroup.value || undefined,
            batch_year: selectedBatchYear.value || undefined,
            profession: selectedProfession.value || undefined,
            status: selectedStatus.value || undefined,
        } });
        members.value = data.data;
        total.value = data.total;
        lastPage.value = data.last_page;
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not load members.';
    } finally {
        loading.value = false;
    }
};

const loadPendingCount = async () => {
    if (!auth.hasPermission('approve-members')) return;
    try {
        const { data } = await axios.get('/api/v1/members/pending');
        pendingCount.value = data.total;
    } catch {
        pendingCount.value = 0;
    }
};

watch([searchQuery, selectedBloodGroup, selectedBatchYear, selectedProfession, selectedStatus], () => {
    page.value = 1;
    clearTimeout(debounce);
    debounce = setTimeout(loadMembers, 250);
});
watch(page, loadMembers);

const createMember = async (close) => {
    saving.value = true;
    formError.value = '';
    try {
        const { data } = await axios.post('/api/v1/members', { ...form.value, batch_year: Number(form.value.batch_year), email: form.value.email || null, blood_group: form.value.blood_group || null });
        message.value = `Member ${data.full_name} created with code ${data.member_code}.`;
        form.value = emptyForm();
        close();
        await loadMembers();
    } catch (requestError) {
        formError.value = Object.values(requestError.response?.data?.errors || {})[0]?.[0] || requestError.response?.data?.message || 'Could not create member.';
    } finally {
        saving.value = false;
    }
};

const exportMembers = async () => {
    try {
        const response = await axios.get('/api/v1/members/export', { responseType: 'blob' });
        const url = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'ns12-members.csv';
        link.click();
        URL.revokeObjectURL(url);
    } catch {
        error.value = 'Could not export members.';
    }
};

onMounted(() => { loadMembers(); loadPendingCount(); });
</script>
