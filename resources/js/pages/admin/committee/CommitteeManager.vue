<template>
    <AdminLayout title="Committee & Leadership Manager" subtitle="Manage terms, designations, and assignment history.">
        <div class="space-y-6">
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <select v-model="selectedTerm" class="h-11 min-w-64 rounded-xl border border-border-main bg-white px-3 text-sm">
                    <option value="">Select a committee</option>
                    <option v-for="term in committees" :key="term.id" :value="String(term.id)">
                        {{ term.committee_name }} {{ term.status ? '' : '(Archived)' }}
                    </option>
                </select>
                <div class="flex flex-wrap gap-2">
                    <BaseButton v-if="auth.hasPermission('create-committee')" variant="outline" size="sm" @click="openTerm()">+ New term</BaseButton>
                    <BaseButton v-if="selected && auth.hasPermission('edit-committee')" variant="outline" size="sm" @click="openTerm(selected)">Edit term</BaseButton>
                    <BaseButton v-if="selected?.status && auth.hasPermission('delete-committee')" variant="danger" size="sm" @click="archiveTerm">Archive term</BaseButton>
                    <BaseButton v-if="selected?.status && auth.hasPermission('assign-committee-members')" variant="primary" size="sm" @click="openAssignment()">+ Assign member</BaseButton>
                </div>
            </div>

            <BaseCard v-if="selected" :title="selected.committee_name" :subtitle="`${selected.committee_type} · ${selected.start_date?.slice(0, 10)} to ${selected.end_date?.slice(0, 10) || 'present'}`">
                <p v-if="selected.description" class="mb-4 text-sm text-text-muted">{{ selected.description }}</p>
                <BaseTable col-span="5">
                    <template #head>
                        <th class="px-5 py-3">Order</th>
                        <th class="px-5 py-3">Designation</th>
                        <th class="px-5 py-3">Member</th>
                        <th class="px-5 py-3">Profession</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </template>
                    <template #body>
                        <tr v-for="assignment in assignments" :key="assignment.id" class="text-xs hover:bg-slate-50">
                            <td class="px-5 py-3">{{ assignment.serial || '—' }}</td>
                            <td class="px-5 py-3 font-bold">{{ assignment.designation }}</td>
                            <td class="px-5 py-3">
                                <p class="font-bold">{{ assignment.member?.full_name }}</p>
                                <p class="font-mono text-primary">{{ assignment.member?.member_code }}</p>
                            </td>
                            <td class="px-5 py-3">{{ assignment.member?.profession || '—' }}</td>
                            <td class="px-5 py-3 text-right">
                                <template v-if="auth.hasPermission('assign-committee-members') && selected.status">
                                    <button type="button" class="mr-3 font-semibold text-primary" @click="openAssignment(assignment)">Edit</button>
                                    <button type="button" class="font-semibold text-danger" @click="removeAssignment(assignment)">Remove</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="assignments.length === 0"><td colspan="5" class="p-8 text-center text-text-muted">No active assignments in this term.</td></tr>
                    </template>
                </BaseTable>
            </BaseCard>
            <BaseCard v-else><p class="text-sm text-text-muted">No committee term has been created yet.</p></BaseCard>

            <BaseModal v-model="isTermOpen" :title="editingTerm ? 'Edit committee term' : 'Create committee term'" max-width="md">
                <div class="space-y-3">
                    <BaseInput v-model="termForm.committee_name" label="Term name" required />
                    <label class="block text-sm font-semibold">Type
                        <select v-model="termForm.committee_type" class="mt-1 w-full rounded-xl border border-border-main p-3 text-sm">
                            <option value="executive">Executive</option><option value="advisor">Advisor</option><option value="special">Special</option>
                        </select>
                    </label>
                    <BaseInput v-model="termForm.start_date" label="Start date" type="date" required />
                    <BaseInput v-model="termForm.end_date" label="End date (optional)" type="date" />
                    <BaseTextarea v-model="termForm.description" label="Description (optional)" />
                    <p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p>
                </div>
                <template #footer="{ close }">
                    <BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton>
                    <BaseButton variant="primary" size="sm" :loading="saving" @click="saveTerm(close)">Save term</BaseButton>
                </template>
            </BaseModal>

            <BaseModal v-model="isAssignmentOpen" :title="editingAssignment ? 'Edit assignment' : 'Assign member'" max-width="md">
                <div class="space-y-3">
                    <BaseInput v-if="!editingAssignment" v-model="memberSearch" label="Search active members" placeholder="Name or code" />
                    <label v-if="!editingAssignment" class="block text-sm font-semibold">Member
                        <select v-model="assignmentForm.member_id" class="mt-1 w-full rounded-xl border border-border-main p-3 text-sm">
                            <option value="">Choose member</option>
                            <option v-for="member in eligibleMembers" :key="member.id" :value="String(member.id)">{{ member.full_name }} ({{ member.member_code }})</option>
                        </select>
                    </label>
                    <BaseInput v-model="assignmentForm.designation" label="Designation" placeholder="President, Treasurer, Advisor…" required />
                    <BaseInput v-model="assignmentForm.serial" label="Display order" type="number" />
                    <p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p>
                </div>
                <template #footer="{ close }">
                    <BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton>
                    <BaseButton variant="primary" size="sm" :loading="saving" @click="saveAssignment(close)">Save assignment</BaseButton>
                </template>
            </BaseModal>
        </div>
    </AdminLayout>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import AdminLayout from '@/layouts/AdminLayout.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseTable from '@/components/ui/BaseTable.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { useAuthStore } from '@/stores/authStore';

const auth = useAuthStore();
const committees = ref([]);
const selectedTerm = ref('');
const selected = computed(() => committees.value.find(term => String(term.id) === selectedTerm.value));
const assignments = computed(() => selected.value?.assignments?.filter(assignment => assignment.is_active) || []);
const eligibleMembers = ref([]);
const memberSearch = ref('');
const isTermOpen = ref(false);
const isAssignmentOpen = ref(false);
const editingTerm = ref(null);
const editingAssignment = ref(null);
const termForm = ref({});
const assignmentForm = ref({});
const saving = ref(false);
const error = ref('');
const formError = ref('');
const message = ref('');
let searchTimer;

const loadTerms = async () => {
    try {
        const { data } = await axios.get('/api/v1/committees');
        committees.value = data;
        if (!committees.value.some(term => String(term.id) === selectedTerm.value)) {
            selectedTerm.value = String(committees.value.find(term => term.status)?.id || committees.value[0]?.id || '');
        }
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not load committees.';
    }
};

const loadEligibleMembers = async () => {
    try {
        const { data } = await axios.get('/api/v1/members', { params: { status: 'active', search: memberSearch.value || undefined, per_page: 100 } });
        eligibleMembers.value = data.data;
    } catch (requestError) {
        formError.value = requestError.response?.data?.message || 'Could not load members.';
    }
};

watch(memberSearch, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadEligibleMembers, 250);
});

const openTerm = (term = null) => {
    editingTerm.value = term;
    termForm.value = term ? {
        committee_name: term.committee_name, committee_type: term.committee_type,
        start_date: term.start_date?.slice(0, 10), end_date: term.end_date?.slice(0, 10) || '',
        description: term.description || '',
    } : { committee_name: '', committee_type: 'executive', start_date: '', end_date: '', description: '' };
    formError.value = '';
    isTermOpen.value = true;
};

const saveTerm = async (close) => {
    saving.value = true;
    formError.value = '';
    try {
        const payload = { ...termForm.value, end_date: termForm.value.end_date || null };
        const { data } = editingTerm.value
            ? await axios.put(`/api/v1/committees/${editingTerm.value.id}`, payload)
            : await axios.post('/api/v1/committees', payload);
        selectedTerm.value = String(data.id);
        message.value = 'Committee term saved.';
        close();
        await loadTerms();
    } catch (requestError) {
        formError.value = Object.values(requestError.response?.data?.errors || {})[0]?.[0] || requestError.response?.data?.message || 'Could not save term.';
    } finally {
        saving.value = false;
    }
};

const archiveTerm = async () => {
    if (!confirm(`Archive ${selected.value.committee_name}?`)) return;
    try {
        await axios.delete(`/api/v1/committees/${selected.value.id}`);
        message.value = 'Committee term archived; its history remains available.';
        await loadTerms();
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not archive term.';
    }
};

const openAssignment = (assignment = null) => {
    editingAssignment.value = assignment;
    assignmentForm.value = assignment ? {
        member_id: String(assignment.member_id), designation: assignment.designation,
        serial: String(assignment.serial || ''),
    } : { member_id: '', designation: '', serial: '' };
    memberSearch.value = '';
    formError.value = '';
    isAssignmentOpen.value = true;
    if (!assignment) loadEligibleMembers();
};

const saveAssignment = async (close) => {
    saving.value = true;
    formError.value = '';
    try {
        const payload = { designation: assignmentForm.value.designation, serial: assignmentForm.value.serial ? Number(assignmentForm.value.serial) : null };
        if (editingAssignment.value) {
            await axios.patch(`/api/v1/committee-assignments/${editingAssignment.value.id}`, payload);
        } else {
            await axios.post(`/api/v1/committees/${selected.value.id}/assignments`, { ...payload, member_id: Number(assignmentForm.value.member_id) });
        }
        message.value = 'Assignment saved.';
        close();
        await loadTerms();
    } catch (requestError) {
        formError.value = Object.values(requestError.response?.data?.errors || {})[0]?.[0] || requestError.response?.data?.message || 'Could not save assignment.';
    } finally {
        saving.value = false;
    }
};

const removeAssignment = async (assignment) => {
    if (!confirm(`Remove ${assignment.member?.full_name} from ${assignment.designation}?`)) return;
    try {
        await axios.delete(`/api/v1/committee-assignments/${assignment.id}`);
        message.value = 'Assignment ended.';
        await loadTerms();
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not remove assignment.';
    }
};

onMounted(loadTerms);
</script>
