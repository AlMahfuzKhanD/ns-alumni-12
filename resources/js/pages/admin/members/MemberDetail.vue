<template>
    <AdminLayout title="Member profile" subtitle="Membership details and committee history">
        <div class="mx-auto max-w-5xl space-y-6">
            <router-link to="/admin/members" class="text-sm font-semibold text-primary hover:underline">← Back to members</router-link>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>
            <p v-if="loading" class="text-sm text-text-muted">Loading member…</p>

            <template v-if="member">
                <BaseCard>
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h2 class="text-2xl font-black">{{ member.full_name }}</h2>
                            <p class="mt-1 font-mono text-sm text-primary">{{ member.member_code || 'Code pending approval' }}</p>
                            <p class="mt-1 text-sm text-text-muted">Batch {{ member.batch_year }} · {{ member.profession || 'Profession not provided' }}</p>
                        </div>
                        <BaseBadge :variant="member.membership_status === 'active' ? 'secondary' : 'warning'">{{ member.membership_status }}</BaseBadge>
                    </div>
                    <dl class="mt-6 grid gap-5 border-t border-border-main pt-6 text-sm sm:grid-cols-2">
                        <div><dt class="text-text-muted">Phone</dt><dd class="font-semibold">{{ member.phone }}</dd></div>
                        <div><dt class="text-text-muted">Email</dt><dd class="font-semibold">{{ member.email || '—' }}</dd></div>
                        <div><dt class="text-text-muted">Blood group</dt><dd class="font-semibold">{{ member.blood_group || '—' }}</dd></div>
                        <div><dt class="text-text-muted">Organization</dt><dd class="font-semibold">{{ member.organization || '—' }}</dd></div>
                        <div><dt class="text-text-muted">Address</dt><dd class="font-semibold">{{ member.address || '—' }}</dd></div>
                        <div><dt class="text-text-muted">Joined</dt><dd class="font-semibold">{{ member.joined_at || '—' }}</dd></div>
                    </dl>
                    <p v-if="member.bio" class="mt-5 text-sm">{{ member.bio }}</p>
                    <p v-if="member.rejection_reason" class="mt-5 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Rejection reason: {{ member.rejection_reason }}</p>
                    <div v-if="auth.hasPermission('edit-members')" class="mt-6 flex flex-wrap gap-2">
                        <BaseButton variant="outline" size="sm" @click="openEdit">Edit profile</BaseButton>
                        <BaseButton v-if="member.membership_status !== 'pending' && !member.rejection_reason && member.membership_status !== 'active'" variant="success" size="sm" @click="changeStatus('active')">Activate</BaseButton>
                        <BaseButton v-if="member.membership_status === 'active'" variant="outline" size="sm" @click="changeStatus('inactive')">Deactivate</BaseButton>
                        <BaseButton v-if="member.membership_status === 'active'" variant="danger" size="sm" @click="changeStatus('suspended')">Suspend</BaseButton>
                    </div>
                    <div v-if="member.membership_status === 'pending' && auth.hasPermission('approve-members')" class="mt-3">
                        <router-link to="/admin/members/pending" class="text-sm font-semibold text-primary hover:underline">Review pending application →</router-link>
                    </div>
                </BaseCard>

                <BaseCard v-if="auth.hasPermission('manage-member-documents')" title="Protected member documents" subtitle="Authorized staff and the member can access these files"><div class="space-y-3"><div v-for="file in documents" :key="file.id" class="flex justify-between gap-3 border-b py-2 text-sm"><a :href="file.url" target="_blank" rel="noopener noreferrer" class="text-primary">{{ file.original_name }}</a><button class="text-danger" @click="removeDocument(file)">Remove</button></div><p v-if="!documents.length" class="text-sm text-text-muted">No documents uploaded.</p><input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" @change="documentFile = $event.target.files[0] || null" /><BaseButton variant="outline" size="sm" :disabled="!documentFile" @click="uploadDocument">Upload document</BaseButton></div></BaseCard>

                <BaseCard title="Committee history" subtitle="Recorded designations and terms">
                    <div v-if="member.assignments?.length" class="space-y-3">
                        <div v-for="assignment in member.assignments" :key="assignment.id" class="rounded-xl border border-border-main p-4 text-sm">
                            <p class="font-bold">{{ assignment.designation }} <span class="font-normal text-text-muted">· {{ assignment.committee?.committee_name }}</span></p>
                            <p class="mt-1 text-xs text-text-muted">{{ assignment.is_active ? 'Assignment active' : 'Assignment ended' }} · {{ assignment.committee?.start_date }} to {{ assignment.committee?.end_date || 'present' }}</p>
                        </div>
                    </div>
                    <p v-else class="text-sm text-text-muted">No committee assignments recorded.</p>
                </BaseCard>
            </template>

            <BaseModal v-model="isEditOpen" title="Edit member profile" max-width="md">
                <div class="space-y-3">
                    <BaseInput v-model="form.full_name" label="Full name" required />
                    <BaseInput v-model="form.phone" label="Phone" required />
                    <BaseInput v-model="form.email" label="Email" type="email" />
                    <BaseInput v-model="form.batch_year" label="Batch year" type="number" required />
                    <BaseInput v-model="form.address" label="Address" />
                    <BaseInput v-model="form.blood_group" label="Blood group" />
                    <BaseInput v-model="form.profession" label="Profession" />
                    <BaseInput v-model="form.organization" label="Organization" />
                    <BaseTextarea v-model="form.bio" label="Bio" />
                    <p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p>
                </div>
                <template #footer="{ close }">
                    <BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton>
                    <BaseButton variant="primary" size="sm" :loading="saving" @click="saveProfile(close)">Save changes</BaseButton>
                </template>
            </BaseModal>
        </div>
    </AdminLayout>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import AdminLayout from '@/layouts/AdminLayout.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { useAuthStore } from '@/stores/authStore';

const route = useRoute();
const auth = useAuthStore();
const member = ref(null); const documents = ref([]); const documentFile = ref(null);
const form = ref({});
const isEditOpen = ref(false);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const formError = ref('');
const message = ref('');

const load = async () => {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(`/api/v1/members/${route.params.id}`);
        member.value = data;
        if (auth.hasPermission('manage-member-documents')) documents.value = (await axios.get('/api/v1/media', { params: { collection: 'member_document', related_id: data.id } })).data;
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not load member.';
    } finally {
        loading.value = false;
    }
};

const openEdit = () => {
    form.value = Object.fromEntries(['full_name', 'phone', 'email', 'batch_year', 'address', 'blood_group', 'profession', 'organization', 'bio']
        .map(key => [key, member.value[key] ?? '']));
    isEditOpen.value = true;
};

const saveProfile = async (close) => {
    saving.value = true;
    formError.value = '';
    try {
        await axios.put(`/api/v1/members/${member.value.id}`, { ...form.value, batch_year: Number(form.value.batch_year), email: form.value.email || null });
        close();
        message.value = 'Profile updated.';
        await load();
    } catch (requestError) {
        formError.value = Object.values(requestError.response?.data?.errors || {})[0]?.[0] || requestError.response?.data?.message || 'Could not save profile.';
    } finally {
        saving.value = false;
    }
};

const changeStatus = async (status) => {
    if (!confirm(`Change ${member.value.full_name}'s status to ${status}?`)) return;
    try {
        await axios.patch(`/api/v1/members/${member.value.id}/status`, { status });
        message.value = `Status changed to ${status}.`;
        await load();
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Could not change status.';
    }
};

const uploadDocument = async () => { if (!documentFile.value) return; try { const body = new FormData(); body.append('collection', 'member_document'); body.append('related_id', member.value.id); body.append('file', documentFile.value); await axios.post('/api/v1/media', body); documentFile.value = null; message.value = 'Document uploaded.'; await load(); } catch (e) { error.value = Object.values(e.response?.data?.errors || {})[0]?.[0] || e.response?.data?.message || 'Could not upload document.'; } };
const removeDocument = async file => { if (!confirm('Remove ' + file.original_name + '?')) return; try { await axios.delete('/api/v1/media/' + file.id); message.value = 'Document removed.'; await load(); } catch (e) { error.value = e.response?.data?.message || 'Could not remove document.'; } };
onMounted(load);
</script>
