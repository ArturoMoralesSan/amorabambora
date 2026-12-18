<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Printer } from 'lucide-vue-next';
import { computed } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import PointWait from '@/components/admin/PointWait.vue';
import { useCan } from '@/composables/useCan';
import { confirmAction } from '@/lib/confirm';
import { dateTime, money, STATUS_BADGE } from '@/lib/format';

const props = defineProps<{ sale: any; methods: Record<string, string> }>();

const can = useCan();
const errors = computed(() => Object.values(usePage().props.errors as Record<string, string>));
const states: Record<string, string> = { pending: 'En espera', approved: 'Aprobado', cancelled: 'No cobrado', refunded: 'Devuelto' };
const waiting = computed(() => props.sale.payments.find((p: any) => p.method === 'point' && p.status === 'pending'));

const print = () => window.open(`/admin/sales/${props.sale.id}/ticket`, '_blank', 'width=420,height=680');

/** La venta se devuelve completa, aunque se haya pagado de varias formas. */
const approved = computed(() => props.sale.payments.filter((p: any) => p.status === 'approved'));

const refund = async () => {
    const byHand = approved.value.filter((p: any) => ['cash', 'transfer'].includes(p.method)).map((p: any) => `${money(p.amount)} en ${props.methods[p.method].toLowerCase()}`);
    const text = `Los productos regresan al inventario.${byHand.length ? ` Entrega tú al cliente: ${byHand.join(' y ')}.` : ''}`;
    const amount = approved.value.reduce((sum: number, p: any) => sum + p.amount, 0);

    if (await confirmAction(`¿Cancelar la venta y devolver ${money(amount)}?`, text, 'Devolver')) {
        router.post(`/admin/payments/${approved.value[0].id}/refund`, {}, { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="sale.folio" />
    <div class="admin-page k-stack">
        <PageHeader eyebrow="Venta" :title="sale.folio" :subtitle="`${dateTime(sale.created_at)}, ${sale.user?.name ?? '—'}`" :actions="[{ label: 'Ticket', icon: Printer, onClick: print, variant: 'secondary' }]" style="margin-bottom: 0" />
        <p v-for="e in errors" :key="e" class="k-notice bad" role="alert">{{ e }}</p>
        <p v-if="sale.status === 'cancelled'" class="k-notice">Venta cancelada: {{ sale.cancel_reason }}.</p>

        <div class="k-split">
            <section class="k-card k-scroll">
                <table class="k-table">
                    <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Descuento</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="i in sale.items" :key="i.id">
                            <td>{{ i.quantity }} × {{ i.description }}</td>
                            <td class="num">{{ money(i.unit_price) }}</td>
                            <td class="num">{{ i.discount > 0 ? `−${money(i.discount)}` : '—' }}</td>
                            <td class="num">{{ money(i.total) }}</td>
                        </tr>
                        <tr v-if="sale.coupon_discount > 0"><td colspan="3">Cupón {{ sale.coupon_code }}</td><td class="num">−{{ money(sale.coupon_discount) }}</td></tr>
                        <tr><td colspan="3"><b>Total</b></td><td class="num"><b>{{ money(sale.total) }}</b></td></tr>
                    </tbody>
                </table>
            </section>

            <section class="k-card k-stack">
                <h2 style="margin: 0">Pago</h2>
                <PointWait v-if="waiting && can('pos.sell')" :payment-id="waiting.id" @done="router.reload()" />
                <div v-for="p in sale.payments" :key="p.id" class="k-stack">
                    <div class="k-between"><b>{{ methods[p.method] }} {{ money(p.amount) }}</b><span class="badge" :class="STATUS_BADGE[p.status]">{{ states[p.status] }}</span></div>
                    <p v-if="p.detail" class="k-muted">{{ p.detail }}</p>
                </div>
                <button v-if="approved.length && can('payments.refund')" type="button" class="admin-btn admin-btn-secondary" @click="refund">Cancelar y devolver</button>
            </section>
        </div>
    </div>
</template>
