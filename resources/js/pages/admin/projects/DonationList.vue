<template>
    <AdminLayout title="Donations" subtitle="Verify contributions before they affect project totals and the ledger">
        <div class="space-y-6">
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <div class="flex flex-wrap gap-3"><select v-model="status" class="rounded-xl border bg-white p-2 text-sm"><option value="">All statuses</option><option value="pending">Pending</option><option value="verified">Verified</option><option value="rejected">Rejected</option></select><select v-model="projectId" class="rounded-xl border bg-white p-2 text-sm"><option value="">All projects</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.title }}</option></select><router-link to="/admin/projects" class="self-center text-sm font-semibold text-primary">Manage projects →</router-link></div>
            <BaseCard no-padding><BaseTable col-span="7"><template #head><th class="px-4 py-3">Submitted</th><th class="px-4 py-3">Donor</th><th class="px-4 py-3">Project</th><th class="px-4 py-3">Method / reference</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Actions</th></template><template #body>
                <tr v-for="donation in donations" :key="donation.id" class="text-xs"><td class="px-4 py-3">{{ date(donation.donation_date) }}</td><td class="px-4 py-3"><strong>{{ donation.donor_name }}</strong><p class="text-text-muted">{{ donation.donor_phone }} · {{ donation.visibility }}</p></td><td class="px-4 py-3">{{ donation.project?.title }}</td><td class="px-4 py-3">{{ donation.payment_method }}<p class="font-mono">{{ donation.transaction_no || '—' }}</p></td><td class="px-4 py-3 font-bold">৳ {{ money(donation.amount) }}</td><td class="px-4 py-3"><BaseBadge :variant="donation.status === 'verified' ? 'secondary' : 'warning'">{{ donation.status }}</BaseBadge></td><td class="px-4 py-3 text-right"><div class="flex justify-end gap-2"><button v-if="donation.payment_proof" type="button" class="font-semibold text-primary" @click="downloadProof(donation.id)">Proof</button><button v-if="donation.status === 'pending' && auth.hasPermission('manage-donations')" type="button" class="font-semibold text-secondary" @click="verify(donation)">Verify</button><button v-if="donation.status === 'pending' && auth.hasPermission('manage-donations')" type="button" class="font-semibold text-danger" @click="reject(donation)">Reject</button><button v-if="donation.status === 'verified'" type="button" class="font-semibold text-primary" @click="receipt = donation">Receipt</button></div></td></tr>
                <tr v-if="!loading && !donations.length"><td colspan="7" class="p-8 text-center text-text-muted">No donations found.</td></tr><tr v-if="loading"><td colspan="7" class="p-8 text-center text-text-muted">Loading…</td></tr>
            </template><template #pagination><span class="text-xs">Page {{ page }} of {{ lastPage }}</span><div class="flex gap-2"><BaseButton variant="outline" size="sm" :disabled="page <= 1" @click="page--">Previous</BaseButton><BaseButton variant="outline" size="sm" :disabled="page >= lastPage" @click="page++">Next</BaseButton></div></template></BaseTable></BaseCard>
            <BaseModal :model-value="!!receipt" title="Verified donation receipt" max-width="md" @update:model-value="receipt = null"><div v-if="receipt" id="donation-receipt" class="space-y-3 border bg-white p-6 text-sm"><h2 class="text-lg font-black">Alumni Association of NS - 12</h2><p class="font-mono">{{ receipt.receipt_no }}</p><p><strong>Donor:</strong> {{ receipt.donor_name }}</p><p><strong>Project:</strong> {{ receipt.project?.title }}</p><p><strong>Amount:</strong> ৳ {{ money(receipt.amount) }}</p><p><strong>Date:</strong> {{ date(receipt.donation_date) }}</p><p><strong>Method:</strong> {{ receipt.payment_method }}</p><p v-if="receipt.transaction_no"><strong>Reference:</strong> {{ receipt.transaction_no }}</p></div><template #footer="{ close }"><BaseButton variant="outline" size="sm" @click="close">Close</BaseButton><BaseButton variant="primary" size="sm" @click="printReceipt">Print / Save as PDF</BaseButton></template></BaseModal>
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
import BaseModal from '@/components/ui/BaseModal.vue';
import { useAuthStore } from '@/stores/authStore';

const auth = useAuthStore(); const donations = ref([]); const projects = ref([]); const status = ref(''); const projectId = ref(''); const page = ref(1); const lastPage = ref(1); const loading = ref(false); const error = ref(''); const message = ref(''); const receipt = ref(null);
const money = amount => Number(amount || 0).toFixed(2); const date = value => new Date(value).toLocaleString(); const printReceipt = () => window.print();
const load = async () => { loading.value = true; try { const { data } = await axios.get('/api/v1/donations', { params: { status: status.value || undefined, project_id: projectId.value || undefined, page: page.value } }); donations.value = data.data; lastPage.value = data.last_page; } catch (e) { error.value = e.response?.data?.message || 'Could not load donations.'; } finally { loading.value = false; } };
const loadProjects = async () => { try { projects.value = (await axios.get('/api/v1/projects', { params: { per_page: 100 } })).data.data; } catch { projects.value = []; } };
watch([status, projectId], () => { page.value = 1; load(); }); watch(page, load);
const verify = async donation => { if (!confirm('Verify this payment and add it to the project ledger?')) return; try { await axios.post('/api/v1/donations/' + donation.id + '/verify'); message.value = 'Donation verified; project total and ledger updated.'; load(); } catch (e) { error.value = e.response?.data?.message || 'Verification failed.'; } };
const reject = async donation => { const reason = prompt('Reason for rejection:'); if (!reason?.trim()) return; try { await axios.post('/api/v1/donations/' + donation.id + '/reject', { reason: reason.trim() }); message.value = 'Donation rejected.'; load(); } catch (e) { error.value = e.response?.data?.message || 'Rejection failed.'; } };
const downloadProof = async id => { try { const response = await axios.get('/api/v1/donations/' + id + '/proof', { responseType: 'blob' }); const url = URL.createObjectURL(response.data); const link = document.createElement('a'); link.href = url; link.download = 'donation-proof'; link.click(); URL.revokeObjectURL(url); } catch { error.value = 'Could not download proof.'; } };
onMounted(() => { load(); loadProjects(); });
</script>

<style>
@media print { body * { visibility: hidden !important; } #donation-receipt, #donation-receipt * { visibility: visible !important; } #donation-receipt { position: absolute; top: 0; left: 0; width: 100%; border: 0; } }
</style>
