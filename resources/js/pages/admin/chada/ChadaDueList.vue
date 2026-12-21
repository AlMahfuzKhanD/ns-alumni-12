<template>
    <AdminLayout title="Monthly Chada" subtitle="Live dues, payment collection, and receipts">
        <div class="space-y-6">
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <p v-if="message" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ message }}</p>
            <div class="flex flex-wrap items-end gap-3">
                <label class="text-sm font-semibold">Year<input v-model.number="year" type="number" min="1900" max="9999" class="mt-1 block w-28 rounded-xl border p-2" /></label>
                <label class="text-sm font-semibold">Month<select v-model.number="month" class="mt-1 block rounded-xl border bg-white p-2"><option v-for="(name, i) in months" :key="name" :value="i + 1">{{ name }}</option></select></label>
                <BaseButton v-if="auth.hasPermission('create-chada')" variant="outline" size="sm" @click="openSetting">Set yearly rate</BaseButton>
                <BaseButton v-if="auth.hasPermission('create-chada')" variant="primary" size="sm" :loading="busy" @click="generate">Generate dues</BaseButton>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <BaseCard title="Payable"><p class="text-2xl font-black">৳ {{ money(report.payable) }}</p></BaseCard>
                <BaseCard title="Collected"><p class="text-2xl font-black text-secondary">৳ {{ money(report.paid) }}</p></BaseCard>
                <BaseCard title="Outstanding"><p class="text-2xl font-black text-danger">৳ {{ money(report.outstanding) }}</p><p class="text-xs text-text-muted">{{ report.members_with_dues || 0 }} open dues</p></BaseCard>
            </div>
            <BaseCard no-padding>
                <BaseTable col-span="7">
                    <template #toolbar><div class="flex w-full justify-between gap-3"><strong class="text-sm">{{ months[month - 1] }} {{ year }} dues</strong><select v-model="status" class="rounded-lg border bg-white p-2 text-xs"><option value="">All statuses</option><option value="pending">Pending</option><option value="partial">Partial</option><option value="paid">Paid</option><option value="cancelled">Cancelled</option></select></div></template>
                    <template #head><th class="px-4 py-3">Code</th><th class="px-4 py-3">Member</th><th class="px-4 py-3">Payable</th><th class="px-4 py-3">Paid</th><th class="px-4 py-3">Due</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Action</th></template>
                    <template #body>
                        <tr v-for="due in dues" :key="due.id" class="text-xs"><td class="px-4 py-3 font-mono text-primary">{{ due.member?.member_code || '—' }}</td><td class="px-4 py-3 font-semibold">{{ due.member?.full_name }}</td><td class="px-4 py-3">৳ {{ money(due.payable_amount) }}</td><td class="px-4 py-3">৳ {{ money(due.paid_amount) }}</td><td class="px-4 py-3">৳ {{ money(due.due_amount) }}</td><td class="px-4 py-3"><BaseBadge :variant="due.payment_status === 'paid' ? 'secondary' : 'warning'">{{ due.payment_status }}</BaseBadge></td><td class="px-4 py-3 text-right"><button v-if="auth.hasPermission('collect-chada') && Number(due.due_amount) > 0 && due.payment_status !== 'cancelled'" type="button" class="font-semibold text-primary" @click="openCollect(due)">Collect</button></td></tr>
                        <tr v-if="!loading && !dues.length"><td colspan="7" class="p-8 text-center text-text-muted">No dues for this selection.</td></tr><tr v-if="loading"><td colspan="7" class="p-8 text-center text-text-muted">Loading…</td></tr>
                    </template>
                    <template #pagination><span class="text-xs">Page {{ page }} of {{ lastPage }}</span><div class="flex gap-2"><BaseButton variant="outline" size="sm" :disabled="page <= 1" @click="page--">Previous</BaseButton><BaseButton variant="outline" size="sm" :disabled="page >= lastPage" @click="page++">Next</BaseButton></div></template>
                </BaseTable>
            </BaseCard>
            <BaseCard title="Recent payments" subtitle="Open a receipt to print or save as PDF">
                <p v-if="!payments.length" class="text-sm text-text-muted">No payments for this month.</p>
                <div v-for="payment in payments" :key="payment.id" class="flex flex-wrap items-center justify-between gap-2 border-t py-3 text-sm"><div><strong>{{ payment.member?.full_name }}</strong><span class="ml-2 font-mono text-xs">{{ payment.receipt_no }}</span><p class="text-xs text-text-muted">{{ date(payment.payment_date) }} · {{ payment.payment_method }}</p></div><div class="flex gap-3"><strong>৳ {{ money(payment.amount) }}</strong><button type="button" class="font-semibold text-primary" @click="openReceipt(payment.id)">Receipt</button></div></div>
                <div v-if="paymentLastPage > 1" class="flex justify-end gap-3 text-xs"><BaseButton variant="outline" size="sm" :disabled="paymentPage <= 1" @click="paymentPage--">Previous</BaseButton><span>{{ paymentPage }} / {{ paymentLastPage }}</span><BaseButton variant="outline" size="sm" :disabled="paymentPage >= paymentLastPage" @click="paymentPage++">Next</BaseButton></div>
            </BaseCard>
            <BaseModal v-model="settingOpen" title="Yearly monthly rate" max-width="md"><div class="space-y-3"><BaseInput v-model="settingAmount" label="Monthly amount (BDT)" type="number" required /><p class="text-xs text-text-muted">Applies to newly generated dues for {{ year }}. Existing dues keep their amount.</p><p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p></div><template #footer="{ close }"><BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton><BaseButton variant="primary" size="sm" :loading="busy" @click="saveSetting(close)">Save rate</BaseButton></template></BaseModal>
            <BaseModal v-model="collectOpen" title="Record payment" max-width="md"><div class="space-y-3 text-sm"><p><strong>{{ selectedDue?.member?.full_name }}</strong> · Remaining ৳ {{ money(selectedDue?.due_amount) }}</p><BaseInput v-model="paymentForm.amount" label="Amount (BDT)" type="number" required /><label class="block font-semibold">Method<select v-model="paymentForm.payment_method" class="mt-1 block w-full rounded-xl border bg-white p-3"><option value="cash">Cash</option><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="bank">Bank transfer</option></select></label><BaseInput v-model="paymentForm.transaction_no" label="Transaction reference (optional)" /><label class="block font-semibold">Proof (optional; JPG, PNG, PDF; max 5 MB)<input type="file" accept=".jpg,.jpeg,.png,.pdf" class="mt-1 block w-full text-xs" @change="proof = $event.target.files[0] || null" /></label><p v-if="formError" role="alert" class="text-xs text-danger">{{ formError }}</p></div><template #footer="{ close }"><BaseButton variant="outline" size="sm" @click="close">Cancel</BaseButton><BaseButton variant="secondary" size="sm" :loading="busy" @click="savePayment(close)">Record payment</BaseButton></template></BaseModal>
            <BaseModal v-model="receiptOpen" title="Chada receipt" max-width="lg"><div v-if="receipt" id="chada-receipt" class="space-y-3 border bg-white p-6 text-sm"><h2 class="border-b pb-3 text-lg font-black">Alumni Association of NS - 12</h2><p class="font-mono">{{ receipt.receipt_no }}</p><p><strong>Member:</strong> {{ receipt.member?.full_name }} ({{ receipt.member?.member_code }}) · Batch {{ receipt.member?.batch_year }}</p><p><strong>Period:</strong> {{ months[receipt.chada.month - 1] }} {{ receipt.chada.year }}</p><p><strong>Amount received:</strong> ৳ {{ money(receipt.amount) }}</p><p><strong>Date:</strong> {{ date(receipt.payment_date) }} · <strong>Method:</strong> {{ receipt.payment_method }}</p><p v-if="receipt.transaction_no"><strong>Reference:</strong> {{ receipt.transaction_no }}</p><p><strong>Collected by:</strong> {{ receipt.collector?.name }}</p><p v-if="receipt.payment_screenshot"><a :href="'/api/v1/chada-payments/' + receipt.id + '/proof'" class="text-primary">Download proof</a></p></div><template #footer="{ close }"><BaseButton variant="outline" size="sm" @click="close">Close</BaseButton><BaseButton variant="primary" size="sm" @click="printReceipt">Print / Save as PDF</BaseButton></template></BaseModal>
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
import BaseInput from '@/components/ui/BaseInput.vue';
import { useAuthStore } from '@/stores/authStore';

const auth = useAuthStore();
const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const now = new Date();
const year = ref(now.getFullYear()); const month = ref(now.getMonth() + 1); const status = ref('');
const dues = ref([]); const payments = ref([]); const report = ref({});
const page = ref(1); const lastPage = ref(1); const paymentPage = ref(1); const paymentLastPage = ref(1);
const loading = ref(false); const busy = ref(false); const error = ref(''); const formError = ref(''); const message = ref('');
const settingOpen = ref(false); const collectOpen = ref(false); const receiptOpen = ref(false);
const settingAmount = ref(''); const selectedDue = ref(null); const paymentForm = ref({}); const proof = ref(null); const receipt = ref(null);
const money = value => Number(value || 0).toFixed(2);
const date = value => new Date(value).toLocaleString();
const printReceipt = () => window.print();
const loadDues = async () => { loading.value = true; try { const { data } = await axios.get('/api/v1/chadas', { params: { year: year.value, month: month.value, status: status.value || undefined, page: page.value } }); dues.value = data.data; lastPage.value = data.last_page; } catch (e) { error.value = e.response?.data?.message || 'Could not load dues.'; } finally { loading.value = false; } };
const loadPayments = async () => { try { const { data } = await axios.get('/api/v1/chada-payments', { params: { year: year.value, month: month.value, page: paymentPage.value } }); payments.value = data.data; paymentLastPage.value = data.last_page; } catch (e) { error.value = e.response?.data?.message || 'Could not load payments.'; } };
const loadReport = async () => { try { report.value = (await axios.get('/api/v1/chada-reports', { params: { year: year.value, month: month.value } })).data; } catch (e) { error.value = e.response?.data?.message || 'Could not load totals.'; } };
const refresh = () => { loadDues(); loadPayments(); loadReport(); };
watch([year, month], () => { page.value = 1; paymentPage.value = 1; refresh(); }); watch(status, () => { page.value = 1; loadDues(); }); watch(page, loadDues); watch(paymentPage, loadPayments);
const openSetting = async () => { formError.value = ''; try { const { data } = await axios.get('/api/v1/chada-settings'); settingAmount.value = data.find(row => row.year === year.value)?.monthly_amount || ''; } catch { settingAmount.value = ''; } settingOpen.value = true; };
const saveSetting = async close => { busy.value = true; formError.value = ''; try { await axios.put('/api/v1/chada-settings', { year: year.value, monthly_amount: settingAmount.value }); message.value = 'Monthly rate saved.'; close(); } catch (e) { formError.value = Object.values(e.response?.data?.errors || {})[0]?.[0] || e.response?.data?.message || 'Could not save rate.'; } finally { busy.value = false; } };
const generate = async () => { busy.value = true; error.value = ''; try { const { data } = await axios.post('/api/v1/chadas/generate', { year: year.value, month: month.value }); message.value = data.created + ' new dues generated; existing dues kept.'; refresh(); } catch (e) { error.value = Object.values(e.response?.data?.errors || {})[0]?.[0] || e.response?.data?.message || 'Could not generate dues.'; } finally { busy.value = false; } };
const openCollect = due => { selectedDue.value = due; paymentForm.value = { amount: due.due_amount, payment_method: 'cash', transaction_no: '' }; proof.value = null; formError.value = ''; collectOpen.value = true; };
const savePayment = async close => { busy.value = true; formError.value = ''; try { const payload = new FormData(); payload.append('monthly_chada_id', selectedDue.value.id); payload.append('amount', paymentForm.value.amount); payload.append('payment_method', paymentForm.value.payment_method); if (paymentForm.value.transaction_no) payload.append('transaction_no', paymentForm.value.transaction_no); if (proof.value) payload.append('payment_screenshot', proof.value); const { data } = await axios.post('/api/v1/chada-payments', payload); close(); message.value = 'Payment recorded as ' + data.receipt_no; refresh(); await openReceipt(data.id); } catch (e) { formError.value = Object.values(e.response?.data?.errors || {})[0]?.[0] || e.response?.data?.message || 'Could not record payment.'; } finally { busy.value = false; } };
const openReceipt = async id => { try { receipt.value = (await axios.get('/api/v1/chada-payments/' + id)).data; receiptOpen.value = true; } catch (e) { error.value = e.response?.data?.message || 'Could not load receipt.'; } };
onMounted(refresh);
</script>

<style>
@media print {
    body * { visibility: hidden !important; }
    #chada-receipt, #chada-receipt * { visibility: visible !important; }
    #chada-receipt { position: absolute; top: 0; left: 0; width: 100%; border: 0; }
}
</style>
