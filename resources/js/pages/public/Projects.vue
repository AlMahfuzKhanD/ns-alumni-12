<template>
    <PublicLayout>
        <section class="border-b bg-secondary-light/20 py-14 text-center"><h1 class="text-4xl font-black">Charity & Support Projects</h1><p class="mt-3 text-sm text-text-muted">Approved campaigns and verified funding progress</p><router-link to="/help-request" class="mt-4 inline-block text-sm font-semibold text-primary">Request support →</router-link></section>
        <section class="mx-auto max-w-7xl px-4 py-10"><div class="mb-6 flex flex-wrap items-center justify-between gap-3"><div class="flex gap-2"><button v-for="value in ['', 'running', 'completed']" :key="value" type="button" class="rounded-xl px-3 py-2 text-xs font-semibold" :class="status === value ? 'bg-primary text-white' : 'bg-slate-100'" @click="status = value">{{ value || 'All' }}</button></div><span class="text-xs text-text-muted">{{ total }} campaigns</span></div>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p><p v-if="loading" class="text-sm text-text-muted">Loading projects…</p>
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3"><BaseCard v-for="project in projects" :key="project.id" class="flex flex-col justify-between"><div><div class="flex justify-between gap-2"><BaseBadge :variant="project.project_status === 'running' ? 'secondary' : 'neutral'">{{ project.project_status }}</BaseBadge><span class="font-mono text-xs text-text-muted">{{ project.project_code }}</span></div><h2 class="mt-4 text-lg font-bold">{{ project.title }}</h2><p class="mt-2 text-sm text-text-muted">{{ project.short_description }}</p><p class="mt-4 text-xs">For {{ project.beneficiary_name }} · {{ project.project_type }}</p><div class="mt-4 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-secondary" :style="{ width: progress(project) + '%' }"></div></div><div class="mt-2 flex justify-between text-xs"><strong>৳ {{ money(project.collected_amount) }} raised</strong><span>৳ {{ money(project.target_amount) }} target</span></div><p class="mt-1 text-xs text-text-muted">{{ project.verified_donations_count }} verified donations</p></div><router-link :to="'/projects/' + project.slug" class="mt-6 inline-block text-sm font-semibold text-primary">View details →</router-link></BaseCard></div>
            <p v-if="!loading && !projects.length" class="mt-8 text-center text-sm text-text-muted">No approved public projects for this selection.</p><div v-if="lastPage > 1" class="mt-6 flex justify-center gap-3 text-sm"><BaseButton variant="outline" size="sm" :disabled="page <= 1" @click="page--">Previous</BaseButton><span>{{ page }} / {{ lastPage }}</span><BaseButton variant="outline" size="sm" :disabled="page >= lastPage" @click="page++">Next</BaseButton></div>
        </section>
    </PublicLayout>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import axios from 'axios';
import PublicLayout from '@/layouts/PublicLayout.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
const projects = ref([]); const total = ref(0); const status = ref(''); const page = ref(1); const lastPage = ref(1); const loading = ref(false); const error = ref('');
const money = value => Number(value || 0).toLocaleString(); const progress = project => Math.min(100, Math.round(Number(project.collected_amount) / Number(project.target_amount) * 100));
const load = async () => { loading.value = true; try { const { data } = await axios.get('/api/v1/public/projects', { params: { status: status.value || undefined, page: page.value } }); projects.value = data.data; total.value = data.total; lastPage.value = data.last_page; } catch (e) { error.value = e.response?.data?.message || 'Could not load projects.'; } finally { loading.value = false; } };
watch(status, () => { page.value = 1; load(); }); watch(page, load); onMounted(load);
</script>
