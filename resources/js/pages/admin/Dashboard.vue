<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarPlus, ScanBarcode } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import EmptyState from '@/components/admin/EmptyState.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PointWait from '@/components/admin/PointWait.vue';
import { useCan } from '@/composables/useCan';
import { date, isoDate, longDate, money, STATUS_BADGE } from '@/lib/format';

type Occupancy = { used: number; capacity: number };

defineProps<{
    stats: { hotel: Occupancy; daycare: Occupancy; income: { today: number; month: number } | null; attention: number; pending: number };
    unpaid: { id: number; code: string; contact_name: string; starts_on: string; pets: string; balance: number; waiting: number | null }[];
    today: any[];
    lowStock: { id: number; name: string; stock: number }[];
    pointReady: boolean;
}>();

const can = useCan();
const actions = computed(() => [
    ...(can('reservations.create') ? [{ label: 'Nueva reservación', href: '/admin/reservations/create', icon: CalendarPlus }] : []),
    ...(can('pos.sell') ? [{ label: 'Punto de venta', href: '/admin/pos', icon: ScanBarcode, variant: 'secondary' as const }] : []),
]);

/* Cobro con la terminal sin salir de esta pantalla. */
const sending = ref<number | null>(null);

const collect = (id: number) =>
    router.post(`/admin/reservations/${id}/collect`, {}, {
        preserveScroll: true,
        onStart: () => (sending.value = id),
        onError: (errors) => toast.error(Object.values(errors)[0] as string),
        onFinish: () => (sending.value = null),
    });

const done = (status: string, detail: string | null) => {
    if (status === 'approved') {
        toast.success('Pago aprobado. La reservación quedó confirmada.');
    } else {
        toast.error(detail ?? 'El cobro no se completó.');
    }

    router.reload();
};
</script>

<template>
    <Head title="Panel" />
    <div class="admin-page k-stack">
        <PageHeader title="Hoy" :subtitle="longDate(isoDate())" :actions="actions" style="margin-bottom: 0" />

        <p v-if="stats.attention" class="k-notice bad">
            Hay {{ stats.attention }} {{ stats.attention === 1 ? 'reservación' : 'reservaciones' }} por revisar.
            <Link href="/admin/reservations?status=attention">Ver</Link>
        </p>
        <p v-if="!pointReady && can('pos.sell')" class="k-notice">Falta conectar la terminal Point para cobrar con tarjeta. <Link v-if="can('settings.edit')" href="/admin/configuration">Conectarla</Link></p>

        <div class="k-kpis">
            <div class="k-kpi"><span>Hotel esta noche</span><strong>{{ stats.hotel.used }} / {{ stats.hotel.capacity }}</strong><small>lugares ocupados</small></div>
            <div class="k-kpi"><span>Guardería hoy</span><strong>{{ stats.daycare.used }} / {{ stats.daycare.capacity }}</strong><small>lugares ocupados</small></div>
            <div class="k-kpi"><span>Pendientes de pago</span><strong>{{ stats.pending }}</strong><small>reservaciones</small></div>
            <template v-if="stats.income">
                <div class="k-kpi"><span>Cobrado hoy</span><strong>{{ money(stats.income.today) }}</strong></div>
                <div class="k-kpi"><span>Cobrado este mes</span><strong>{{ money(stats.income.month) }}</strong></div>
            </template>
        </div>

        <section v-if="unpaid.length" class="k-card">
            <h2>Por cobrar</h2>
            <div class="k-scroll">
                <table class="k-table">
                    <thead><tr><th>Reservación</th><th>Mascota</th><th>Fecha</th><th class="num">Total</th><th><span class="sr-only">Cobrar</span></th></tr></thead>
                    <tbody>
                        <tr v-for="u in unpaid" :key="u.id">
                            <td><Link v-if="can('reservations.view')" :href="`/admin/reservations/${u.id}`">{{ u.code }}</Link><b v-else>{{ u.code }}</b><br /><span class="k-muted">{{ u.contact_name }}</span></td>
                            <td>{{ u.pets }}</td>
                            <td>{{ date(u.starts_on) }}</td>
                            <td class="num"><b>{{ money(u.balance) }}</b></td>
                            <td style="width: 260px">
                                <PointWait v-if="u.waiting" :key="u.waiting" :payment-id="u.waiting" @done="done" />
                                <button v-else type="button" class="admin-btn admin-btn-primary" :disabled="!pointReady || sending !== null" @click="collect(u.id)">
                                    {{ sending === u.id ? 'Enviando…' : 'Cobrar con Point' }}
                                </button>
                                <Link v-if="!u.waiting && can('reservations.view')" :href="`/admin/reservations/${u.id}`" style="display: inline-block; margin-top: 6px">Otra forma de pago</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="k-split">
            <section class="k-card">
                <h2>Mascotas de hoy</h2>
                <div v-if="today.length" class="k-scroll">
                    <table class="k-table">
                        <thead><tr><th>Hora</th><th>Mascota</th><th>Servicio</th><th>Cliente</th><th>Estado</th></tr></thead>
                        <tbody>
                            <tr v-for="e in today" :key="e.id">
                                <td class="k-num">{{ e.time ?? (e.arrival ? `Llega ${e.arrival_time ?? ''}` : '—') }}</td>
                                <td><Link :href="`/admin/reservations/${e.reservation_id}`">{{ e.pet }}</Link><br /><span class="k-muted">{{ e.size }}</span></td>
                                <td>{{ e.service }}<br /><span class="k-muted">{{ e.category_label }}</span></td>
                                <td>{{ e.contact }}<br /><span class="k-muted">{{ e.phone }}</span></td>
                                <td><span class="badge" :class="STATUS_BADGE[e.status]">{{ e.status_label }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else text="Nadie por atender hoy" sub="Las reservaciones del día aparecerán aquí." />
            </section>

            <section v-if="can('inventory.view')" class="k-card">
                <h2>Por resurtir</h2>
                <table v-if="lowStock.length" class="k-table">
                    <tbody><tr v-for="p in lowStock" :key="p.id"><td>{{ p.name }}</td><td class="num"><span class="badge badge-red">{{ p.stock }}</span></td></tr></tbody>
                </table>
                <EmptyState v-else text="Existencias en orden" />
            </section>
        </div>
    </div>
</template>
