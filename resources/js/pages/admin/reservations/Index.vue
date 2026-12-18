<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarPlus, Eye } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { useCan } from '@/composables/useCan';
import { date, money, STATUS_BADGE } from '@/lib/format';

const props = defineProps<{ reservations: any; filters: { search?: string; status?: string; date?: string }; statuses: Record<string, string> }>();

const can = useCan();
const filters = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '', date: props.filters.date ?? '' });

const apply = () =>
    router.get('/admin/reservations', Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), { preserveState: true, replace: true });

const columns = [
    { key: 'code', label: 'Código' },
    { key: 'starts_on', label: 'Fecha', value: (r: any) => date(r.starts_on) },
    { key: 'contact', label: 'Cliente' },
    { key: 'pets', label: 'Mascota y servicio' },
    { key: 'total', label: 'Total', value: (r: any) => money(r.total) },
    { key: 'status', label: 'Estado' },
];

const actions = [{ key: 'show', label: 'Abrir', icon: Eye, href: (r: any) => `/admin/reservations/${r.id}` }];
const header = computed(() => (can('reservations.create') ? [{ label: 'Nueva reservación', href: '/admin/reservations/create', icon: CalendarPlus }] : []));
</script>

<template>
    <Head title="Reservaciones" />
    <div class="admin-page">
        <PageHeader title="Reservaciones" subtitle="Las del sitio se confirman solas al pagarse." :actions="header" />

        <form class="k-card k-row" style="margin-bottom: 16px" @submit.prevent="apply">
            <input v-model="filters.search" type="search" class="k-input" style="max-width: 280px" placeholder="Código, cliente, teléfono o mascota" aria-label="Buscar" />
            <select v-model="filters.status" class="k-input" style="max-width: 200px" aria-label="Estado" @change="apply">
                <option value="">Todos los estados</option>
                <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
            </select>
            <input v-model="filters.date" type="date" class="k-input" style="max-width: 170px" aria-label="Día" @change="apply" />
            <button type="submit" class="admin-btn admin-btn-primary">Buscar</button>
        </form>

        <DataTable :columns="columns" :pagination="reservations" :actions="actions" counter-label="reservaciones" empty-title="No hay reservaciones" empty-description="Prueba con otros filtros.">
            <template #cell-code="{ row }"><b>{{ row.code }}</b><br /><span class="k-muted">{{ row.source === 'web' ? 'Sitio' : 'Mostrador' }}</span></template>
            <template #cell-contact="{ row }">{{ row.contact_name }}<br /><span class="k-muted">{{ row.contact_phone }}</span></template>
            <template #cell-pets="{ row }">{{ row.pets }}<br /><span class="k-muted">{{ row.services }}</span></template>
            <template #cell-status="{ row }">
                <span class="badge" :class="STATUS_BADGE[row.status]">{{ statuses[row.status] }}</span>
                <span v-if="row.needs_attention" class="badge badge-red">Por revisar</span>
            </template>
        </DataTable>
    </div>
</template>
