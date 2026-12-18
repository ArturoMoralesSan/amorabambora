<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';

import BookingForm from '@/components/booking/BookingForm.vue';
import type { BookingOptions } from '@/components/booking/types';
import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import PawTrail from '@/components/site/PawTrail.vue';
import { postJson } from '@/lib/api';

const props = defineProps<{ banners: Banner[]; booking: BookingOptions; paymentsReady: boolean }>();

const area = new URLSearchParams(usePage().url.split('?')[1] ?? '').get('area') ?? undefined;

const send = async (payload: unknown) => {
    const { url } = await postJson<{ url: string }>('/reservar', payload);
    window.location.href = url;
};

const notice = props.paymentsReady
    ? `Apartamos tu lugar ${props.booking.holdMinutes} minutos mientras pagas el total en Mercado Pago. Con el pago queda confirmada.`
    : 'El pago en línea aún no está activo. Contáctanos para apartar tu lugar.';
</script>

<template>
    <Head title="Reservar" />
    <Hero :banners="banners" />
    <section class="s-section">
        <PawTrail sparse />
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h1>Reserva su lugar</h1>
                    <p>Dinos quién viene, elige el día en el calendario y paga en línea. No necesitas crear una cuenta.</p>
                </div>
            </div>
            <BookingForm :booking="booking" :area="area" :send="send" :notice="notice" :blocked="!paymentsReady" submit-label="Pagar con Mercado Pago" />
        </div>
    </section>
</template>
