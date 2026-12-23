<template>
    <AdminLayout title="Treasurer Financial Desk" subtitle="Live posted ledger and monthly dues">
        <div class="space-y-6"><p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><StatsCard title="Posted balance" :value="money(data.balance)" subtitle="All recorded channels" variant="secondary" :icon="Wallet" /><StatsCard title="Bank balance" :value="money(data.by_method?.bank)" subtitle="Posted bank transactions" variant="primary" :icon="Building2" /><StatsCard title="Cash and mobile" :value="money(mobileBalance)" subtitle="Cash, bKash, Nagad" variant="slate" :icon="Smartphone" /><StatsCard title="Outstanding chada" :value="money(data.outstanding_chada)" :subtitle="`${data.members_with_dues || 0} members with dues`" variant="danger" :icon="AlertCircle" /></div><div class="flex flex-wrap gap-3"><router-link v-if="auth.hasPermission('collect-chada')" to="/admin/chada" class="rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-white">Collect chada and issue receipt</router-link><router-link v-if="auth.hasPermission('create-expense')" to="/admin/accounting" class="rounded-xl border px-4 py-3 text-sm font-semibold">Record expense</router-link><router-link to="/admin/accounting/reports" class="rounded-xl border px-4 py-3 text-sm font-semibold">Financial report</router-link></div><BaseCard title="Latest posted transactions"><div v-for="item in data.recent_transactions || []" :key="item.id" class="grid grid-cols-2 gap-2 border-b py-3 text-sm sm:grid-cols-4"><span class="font-mono">#{{ item.id }} · {{ item.transaction_type }}</span><span class="truncate">{{ item.description }}</span><span>{{ item.payment_method }} · {{ date(item.transaction_date) }}</span><strong :class="item.transaction_type === 'expense' || item.direction === 'debit' ? 'text-danger' : 'text-secondary'">{{ money(item.amount) }}</strong></div><p v-if="!data.recent_transactions?.length" class="text-sm text-text-muted">No posted transactions.</p></BaseCard></div>
    </AdminLayout>
</template>
<script setup>
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import AdminLayout from '@/layouts/AdminLayout.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import StatsCard from '@/components/dashboard/StatsCard.vue';
import { Wallet, Building2, Smartphone, AlertCircle } from 'lucide-vue-next';
import { useAuthStore } from '@/stores/authStore';
const auth = useAuthStore(); const data = ref({}); const error = ref(''); const money = value => '৳ ' + Number(value || 0).toLocaleString(); const date = value => new Date(value).toLocaleDateString();
const mobileBalance = computed(() => ['cash', 'bkash', 'nagad'].reduce((sum, method) => sum + Number(data.value.by_method?.[method] || 0), 0));
onMounted(async () => { try { data.value = (await axios.get('/api/v1/dashboard/treasurer')).data; } catch (e) { error.value = e.response?.data?.message || 'Could not load financial dashboard.'; } });
</script>
