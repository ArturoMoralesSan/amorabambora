<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { dateTime, money } from '@/lib/format';

const props = defineProps<{
    payments: any;
    totals: { method: string; n: number; total: number | string }[];
    methods: Record<string, string>;
    filters: { from: string; to: string; method?: string };
}>();

const filters = reactive({ from: props.filters.from, to: props.filters.to, method: props.filters.method ?? '' });
const apply = () => router.get('/admin/payments', Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), { preserveState: true, replace: true });
const sum = computed(() => props.totals.reduce((t, x) => t + Number(x.total), 0));

const columns = [
    { key: 'paid_at', label: 'Fecha', value: (p: any) => dateTime(p.paid_at) },
    { key: 'owner', label: 'Concepto' },
    { key: 'method', label: 'Forma de pago', value: (p: any) => props.methods[p.method] },
    { key: 'user', label: 'Cobró', value: (p: any) => p.user?.name ?? 'En línea' },
    { key: 'amount', label: 'Importe', value: (p: any) => money(p.amount) },
    { key: 'status', label: 'Estado' },
];
</script>

<template>
    <Head title="Pagos" />
    <div class="admin-page k-stack">
        <PageHeader title="Pagos" subtitle="Todo lo cobrado: reservaciones y ventas." style="margin-bottom: 0" />
        <form class="k-card k-row" @submit.prevent="apply">
            <label class="k-field"><span>Desde</span><input v-model="filters.from" type="date" class="k-input" /></label>
            <label class="k-field"><span>Hasta</span><input v-model="filters.to" type="date" class="k-input" /></label>
            <label class="k-field">
                <span>Forma de pago</span>
                <select v-model="filters.method" class="k-input"><option value="">Todas</option><option v-for="(l, k) in methods" :key="k" :value="k">{{ l }}</option></select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary" style="align-self: flex-end">Consultar</button>
        </form>
        <div class="k-kpis">
            <div class="k-kpi"><span>Total cobrado</span><strong>{{ money(sum) }}</strong></div>
            <div v-for="t in totals" :key="t.method" class="k-kpi"><span>{{ methods[t.method] }}</span><strong>{{ money(t.total) }}</strong><small>{{ t.n }} {{ t.n === 1 ? 'pago' : 'pagos' }}</small></div>
        </div>
        <DataTable :columns="columns" :pagination="payments" counter-label="pagos" empty-title="Sin pagos en estas fechas" empty-description="Cambia el rango para ver otros días.">
            <template #cell-owner="{ row }">
                <Link v-if="row.reservation" :href="`/admin/reservations/${row.reservation.id}`" style="color: var(--ui-accent); font-weight: 600">{{ row.reservation.code }} · {{ row.reservation.contact_name }}</Link>
                <Link v-else-if="row.sale" :href="`/admin/sales/${row.sale.id}`" style="color: var(--ui-accent); font-weight: 600">{{ row.sale.folio }}</Link>
            </template>
            <template #cell-status="{ row }"><span class="badge" :class="row.status === 'approved' ? 'badge-green' : 'badge-amber'">{{ row.status === 'approved' ? 'Cobrado' : 'Devuelto' }}</span></template>
        </DataTable>
    </div>
</template>
