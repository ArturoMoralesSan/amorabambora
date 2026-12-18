<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import PageHeader from '@/components/admin/PageHeader.vue';
import PaymentPanel from '@/components/admin/PaymentPanel.vue';
import type { PaymentParts } from '@/components/admin/PaymentPanel.vue';
import PointWait from '@/components/admin/PointWait.vue';
import { useCan } from '@/composables/useCan';
import { confirmAction } from '@/lib/confirm';
import { date, dateTime, money, STATUS_BADGE } from '@/lib/format';

const props = defineProps<{ reservation: any; sizes: Record<string, string>; pointReady: boolean; onlineReady: boolean }>();

const can = useCan();
const r = computed(() => props.reservation);
const base = computed(() => `/admin/reservations/${r.value.id}`);
const errors = computed(() => Object.values(usePage().props.errors as Record<string, string>));

const methods: Record<string, string> = { point: 'Tarjeta con Point', cash: 'Efectivo', transfer: 'Transferencia', free: 'Sin cargo', mercadopago: 'Mercado Pago en línea' };
const states: Record<string, string> = { pending: 'En espera', approved: 'Aprobado', cancelled: 'No cobrado', refunded: 'Devuelto' };

const waiting = computed(() => r.value.payments.find((p: any) => p.method === 'point' && p.status === 'pending'));
const closed = computed(() => ['cancelled', 'completed', 'expired'].includes(r.value.status));

const busy = ref(false);
const collect = (parts: PaymentParts) =>
    router.post(`${base.value}/collect`, { parts }, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });

const pointDone = (status: string, detail: string | null) => {
    if (status === 'approved') {
        toast.success('Pago aprobado.');
    } else {
        toast.error(detail ?? 'El cobro no se completó.');
    }

    router.reload();
};

const advance = () => router.post(`${base.value}/advance`, {}, { preserveScroll: true });

const cancel = async () => {
    const result = await Swal.fire({
        title: `¿Cancelar ${r.value.code}?`,
        text: 'Se libera el lugar. Si ya se pagó, el dinero se devuelve aparte.',
        input: 'text',
        inputPlaceholder: 'Motivo (opcional)',
        showCancelButton: true,
        confirmButtonText: 'Cancelar reservación',
        cancelButtonText: 'Volver',
        confirmButtonColor: '#b3373c',
    });

    if (result.isConfirmed) {
        router.post(`${base.value}/cancel`, { reason: result.value || null }, { preserveScroll: true });
    }
};

const refund = async (p: any) => {
    const how = ({ cash: 'Entrega el efectivo al cliente.', transfer: 'Haz tú la transferencia de regreso al cliente.' } as Record<string, string>)[p.method] ?? 'Mercado Pago devolverá el dinero a su tarjeta.';

    if (await confirmAction(`¿Devolver ${money(p.amount)}?`, how, 'Devolver')) {
        router.post(`/admin/payments/${p.id}/refund`, {}, { preserveScroll: true });
    }
};

const notes = useForm({ internal_notes: r.value.internal_notes ?? '', needs_attention: r.value.needs_attention });

const copy = async () => {
    await navigator.clipboard.writeText(r.value.url);
    toast.success('Enlace copiado.');
};

const when = (i: any): string =>
    i.category === 'hotel' && i.ends_on
        ? `Del ${date(i.starts_on)} al ${date(i.ends_on)}, ${i.quantity} noches${i.arrival_time ? `, llega ${i.arrival_time}` : ''}`
        : i.slots.map((s: any) => date(s.date, { weekday: 'short', day: 'numeric', month: 'short' }) + (s.time ? ` ${s.time}` : '')).join(' · ');
</script>

<template>
    <Head :title="r.code" />
    <div class="admin-page k-stack">
        <PageHeader :eyebrow="r.source === 'web' ? 'Reservada en el sitio' : `Registró ${r.user?.name ?? 'mostrador'}`" :title="r.code" :subtitle="`Creada el ${dateTime(r.created_at)}`" style="margin-bottom: 0" />

        <p v-for="e in errors" :key="e" class="k-notice bad" role="alert">{{ e }}</p>
        <p v-if="r.needs_attention" class="k-notice bad">Esta reservación necesita revisión: confirma el cupo, la existencia de productos y sus pagos. Al resolverlo, quita la marca en Notas internas.</p>
        <p v-if="r.status === 'cancelled'" class="k-notice">Cancelada el {{ dateTime(r.cancelled_at) }}<template v-if="r.cancel_reason">: {{ r.cancel_reason }}</template></p>

        <div class="k-split">
            <div class="k-stack">
                <section class="k-card">
                    <div class="k-between" style="margin-bottom: 12px">
                        <span class="badge" :class="STATUS_BADGE[r.status]">{{ r.status_label }}</span>
                        <div class="k-row">
                            <button v-if="r.next && can('reservations.edit')" type="button" class="admin-btn admin-btn-primary" @click="advance">{{ r.next === 'in_progress' ? 'Ya llegó' : 'Terminar servicio' }}</button>
                            <button v-if="!closed && can('reservations.cancel')" type="button" class="admin-btn admin-btn-secondary" @click="cancel">Cancelar</button>
                        </div>
                    </div>
                    <div class="k-scroll">
                        <table class="k-table">
                            <thead><tr><th>Concepto</th><th>Mascota</th><th class="num">Precio</th><th class="num">Descuento</th><th class="num">Importe</th></tr></thead>
                            <tbody>
                                <tr v-for="i in r.items" :key="i.id">
                                    <td><b>{{ i.service_id ? i.description : `${i.quantity} × ${i.description}` }}</b><br /><span class="k-muted">{{ when(i) }}</span></td>
                                    <td>
                                        <template v-if="i.pet_name">{{ i.pet_name }}<br /><span class="k-muted">{{ sizes[i.size] }}{{ i.long_hair ? ', pelo largo' : '' }}</span>
                                            <p v-if="i.pet?.notes" class="k-muted"><b>Cuidados:</b> {{ i.pet.notes }}</p></template>
                                    </td>
                                    <td class="num">{{ money(i.unit_price) }}</td>
                                    <td class="num">{{ i.discount > 0 ? `−${money(i.discount)}` : '—' }}<br v-if="i.offer_name" /><span class="k-muted">{{ i.offer_name }}</span></td>
                                    <td class="num">{{ money(i.total) }}</td>
                                </tr>
                                <tr v-if="r.coupon_discount > 0"><td colspan="4">Cupón {{ r.coupon_code }}</td><td class="num">−{{ money(r.coupon_discount) }}</td></tr>
                                <tr><td colspan="4"><b>Total</b></td><td class="num"><b>{{ money(r.total) }}</b></td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="r.payments.length" class="k-card">
                    <h2>Pagos</h2>
                    <div class="k-scroll">
                        <table class="k-table">
                            <tbody>
                                <tr v-for="p in r.payments" :key="p.id">
                                    <td><b>{{ methods[p.method] }}</b><br /><span class="k-muted">{{ dateTime(p.paid_at ?? p.created_at) }}{{ p.user ? `, ${p.user.name}` : '' }}</span></td>
                                    <td><span class="badge" :class="STATUS_BADGE[p.status]">{{ states[p.status] }}</span><br /><span class="k-muted">{{ p.detail }}</span></td>
                                    <td class="num">{{ money(p.amount) }}</td>
                                    <td class="num"><button v-if="p.status === 'approved' && can('payments.refund')" type="button" class="action-btn" @click="refund(p)">Devolver</button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="can('reservations.edit')" class="k-card">
                    <h2>Notas internas</h2>
                    <form class="k-stack" @submit.prevent="notes.put(`${base}/notes`, { preserveScroll: true })">
                        <textarea v-model="notes.internal_notes" class="k-input" aria-label="Notas internas" placeholder="Solo las ve el personal." />
                        <div class="k-between">
                            <label class="k-row"><input v-model="notes.needs_attention" type="checkbox" class="size-4 accent-[#4e3c57]" /> Marcar por revisar</label>
                            <button type="submit" class="admin-btn admin-btn-secondary" :disabled="notes.processing">Guardar notas</button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="k-stack">
                <section class="k-card">
                    <h2>Cliente</h2>
                    <Link v-if="can('customers.view')" :href="`/admin/customers/${r.customer_id}`" style="color: var(--ui-accent); font-weight: 700">{{ r.contact_name }}</Link>
                    <b v-else>{{ r.contact_name }}</b>
                    <p><a :href="`tel:${r.contact_phone}`">{{ r.contact_phone }}</a></p>
                    <p class="k-muted" style="overflow-wrap: anywhere">{{ r.contact_email }}</p>
                    <p v-if="r.notes" style="margin-top: 10px">“{{ r.notes }}”</p>
                </section>

                <section v-if="r.status === 'pending'" class="k-card k-stack">
                    <div><span class="k-muted">Por cobrar</span><p class="k-total">{{ money(r.balance) }}</p></div>
                    <template v-if="can('pos.sell')">
                        <PointWait v-if="waiting" :key="waiting.id" :payment-id="waiting.id" @done="pointDone" />
                        <PaymentPanel v-else :total="r.balance" :point-ready="pointReady" :busy="busy" @pay="collect" />
                    </template>
                    <div v-if="onlineReady" class="k-field">
                        <span>O manda el enlace para pagar en línea</span>
                        <button type="button" class="admin-btn admin-btn-secondary" @click="copy">Copiar enlace de pago</button>
                    </div>
                </section>
                <p v-else-if="r.status === 'expired'" class="k-notice">No se pagó a tiempo y el lugar se liberó.</p>
            </div>
        </div>
    </div>
</template>
