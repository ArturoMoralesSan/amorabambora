<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye } from 'lucide-vue-next';
import { reactive } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { dateTime, money } from '@/lib/format';

const props = defineProps<{ sales: any; filters: { search?: string; date?: string }; methods: Record<string, string> }>();

const filters = reactive({ search: props.filters.search ?? '', date: props.filters.date ?? '' });
const apply = () => router.get('/admin/sales', Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), { preserveState: true, replace: true });

const states: Record<string, [string, string]> = { pending: ['En espera', 'badge-amber'], completed: ['Cobrada', 'badge-green'], cancelled: ['Cancelada', 'badge-red'] };
const columns = [
    { key: 'folio', label: 'Folio' },
    { key: 'created_at', label: 'Fecha', value: (r: any) => dateTime(r.created_at) },
    { key: 'user', label: 'Atendió', value: (r: any) => r.user?.name },
    { key: 'method', label: 'Pago', value: (r: any) => r.payments.map((p: any) => props.methods[p.method]).join(', ') },
    { key: 'total', label: 'Total', value: (r: any) => money(r.total) },
    { key: 'status', label: 'Estado' },
];
</script>

<template>
    <Head title="Ventas" />
    <div class="admin-page">
        <PageHeader title="Ventas" subtitle="Ventas de mostrador. Las reservaciones se ven en Pagos." />
        <form class="k-card k-row" style="margin-bottom: 16px" @submit.prevent="apply">
            <input v-model="filters.search" type="search" class="k-input" style="max-width: 220px" placeholder="Folio" aria-label="Folio" />
            <input v-model="filters.date" type="date" class="k-input" style="max-width: 170px" aria-label="Día" @change="apply" />
            <button type="submit" class="admin-btn admin-btn-primary">Buscar</button>
        </form>
        <DataTable :columns="columns" :pagination="sales" :actions="[{ key: 'show', label: 'Abrir', icon: Eye, href: (r: any) => `/admin/sales/${r.id}` }]" counter-label="ventas" empty-title="No hay ventas" empty-description="Las ventas del punto de venta aparecerán aquí.">
            <template #cell-status="{ row }"><span class="badge" :class="states[row.status][1]">{{ states[row.status][0] }}</span></template>
        </DataTable>
    </div>
</template>
