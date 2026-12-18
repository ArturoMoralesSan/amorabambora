<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

import PawTrail from '@/components/site/PawTrail.vue';
import { ApiError, getJson, postJson } from '@/lib/api';
import { date, longDate, money } from '@/lib/format';

type Item = {
    id: number;
    category: string;
    description: string;
    pet_name: string | null;
    quantity: number;
    discount: number;
    offer_name: string | null;
    total: number;
    service_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    arrival_time: string | null;
    slots: { date: string; time: string | null }[];
};

const props = defineProps<{
    reservation: {
        code: string;
        token: string;
        status: string;
        contact_name: string;
        coupon_code: string | null;
        coupon_discount: number;
        total: number;
        expires_at: string | null;
        items: Item[];
    };
    returning: boolean;
    checkin: string;
    checkout: string;
}>();

const base = `/reservacion/${props.reservation.token}`;
const pending = computed(() => props.reservation.status === 'pending');

const heading = computed(
    () =>
        ({
            pending: props.returning ? 'Estamos verificando tu pago' : 'Tu lugar está apartado',
            confirmed: '¡Reservación confirmada!',
            in_progress: 'Tu mascota está con nosotros',
            completed: 'Servicio terminado. ¡Gracias!',
            cancelled: 'Reservación cancelada',
            expired: 'El tiempo para pagar terminó',
        })[props.reservation.status] ?? props.reservation.status,
);

/* ---------- Cuenta regresiva y consulta del pago ---------- */

const now = ref(Date.now());
const left = computed(() => (props.reservation.expires_at ? Math.max(0, Math.floor((new Date(props.reservation.expires_at).getTime() - now.value) / 1000)) : null));
const timers: number[] = [];

const check = async () => {
    const { status } = await getJson<{ status: string }>(`${base}/estado`).catch(() => ({ status: props.reservation.status }));

    if (status !== props.reservation.status) {
        router.visit(base, { replace: true });
    }
};

onMounted(() => {
    if (pending.value) {
        timers.push(window.setInterval(() => (now.value = Date.now()), 1000));
        timers.push(window.setInterval(check, props.returning ? 5000 : 15000));
    }
});
onBeforeUnmount(() => timers.forEach((t) => window.clearInterval(t)));

const paying = ref(false);
const error = ref('');

const pay = async () => {
    paying.value = true;
    error.value = '';

    try {
        window.location.href = (await postJson<{ url: string }>(`${base}/pagar`)).url;
    } catch (e) {
        error.value = e instanceof ApiError ? e.first : 'No se pudo abrir el pago.';
        paying.value = false;
    }
};

const when = (i: Item): string =>
    i.category === 'hotel' && i.starts_on && i.ends_on
        ? `Entrada ${date(i.starts_on)}, ${i.arrival_time ?? props.checkin}. Salida ${date(i.ends_on)}, antes de las ${props.checkout}.`
        : i.slots.map((s) => longDate(s.date) + (s.time ? `, ${s.time}` : '')).join(' · ');
</script>

<template>
    <Head :title="`Reservación ${reservation.code}`"><meta name="robots" content="noindex" /></Head>
    <section class="s-section">
        <PawTrail sparse />
        <div class="s-wrap">
            <div class="r-card">
                <div aria-live="polite">
                    <h1 style="font-size: clamp(28px, 4vw, 40px)">{{ heading }}</h1>
                    <p class="r-code">{{ reservation.code }}</p>
                </div>

                <template v-if="pending">
                    <p v-if="returning">Si ya pagaste, esta página se actualiza sola en unos segundos. Si no terminaste, puedes volver a intentarlo.</p>
                    <p v-else>
                        Para confirmarla paga el total en línea.<template v-if="left !== null"> Te guardamos el lugar {{ Math.floor(left / 60) }}:{{ String(left % 60).padStart(2, '0') }} minutos más.</template>
                    </p>
                    <p v-if="error" class="b-alert" role="alert">{{ error }}</p>
                    <button type="button" class="s-btn" :disabled="paying || left === 0" @click="pay">{{ paying ? 'Abriendo Mercado Pago…' : `Pagar ${money(reservation.total)}` }}</button>
                </template>
                <p v-else-if="reservation.status === 'confirmed'">Recibimos tu pago, {{ reservation.contact_name }}. Guarda este código: te lo pediremos al llegar.</p>
                <p v-else-if="reservation.status === 'expired'">El lugar se liberó y no se hizo ningún cobro. Puedes <Link href="/reservar" class="s-link">reservar de nuevo</Link>.</p>

                <div class="r-lines">
                    <div v-for="i in reservation.items" :key="i.id">
                        <span>
                            <b>{{ i.service_id ? i.description : `${i.quantity} × ${i.description}` }}</b><template v-if="i.pet_name"> · {{ i.pet_name }}</template>
                            <small>{{ when(i) }}</small>
                            <small v-if="i.discount > 0">{{ i.offer_name }}: −{{ money(i.discount) }}</small>
                        </span>
                        <span>{{ money(i.total) }}</span>
                    </div>
                    <div v-if="reservation.coupon_discount > 0"><span>Cupón {{ reservation.coupon_code }}</span><span>−{{ money(reservation.coupon_discount) }}</span></div>
                    <div style="border-top: 2px solid #4e3c57; font-size: 20px; font-weight: 700"><span>Total</span><span>{{ money(reservation.total) }}</span></div>
                </div>
            </div>
        </div>
    </section>
</template>
