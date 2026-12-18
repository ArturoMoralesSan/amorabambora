<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import BookingForm from '@/components/booking/BookingForm.vue';
import type { BookingOptions } from '@/components/booking/types';
import { useCan } from '@/composables/useCan';
import { ApiError } from '@/lib/api';

const props = defineProps<{ booking: BookingOptions; pointReady: boolean }>();

const can = useCan();
const canCharge = computed(() => props.pointReady && can('pos.sell'));
const charge = ref(canCharge.value);

const send = (payload: unknown) =>
    new Promise<void>((resolve, reject) =>
        router.post('/admin/reservations', { ...(payload as any), charge: canCharge.value && charge.value }, {
            onSuccess: () => resolve(),
            onError: (errors) => reject(new ApiError(Object.values(errors)[0] as string, 422)),
            onFinish: () => resolve(),
        }),
    );
</script>

<template>
    <Head title="Nueva reservación" />
    <div class="admin-page">
        <PageHeader title="Nueva reservación" subtitle="El lugar queda apartado hasta que la cobres o la canceles." />
        <BookingForm
            :booking="booking"
            admin
            :send="send"
            :submit-label="canCharge && charge ? 'Crear y cobrar con Point' : 'Crear reservación'"
            :notice="canCharge && charge ? 'Al crearla, el total se manda a la terminal. Si pagará con efectivo, transferencia o varias formas, quita la marca.' : 'Al crearla eliges cómo paga: tarjeta, efectivo, transferencia o varias.'"
        >
            <template v-if="can('pos.sell')" #payment>
                <label v-if="pointReady" class="b-charge"><input v-model="charge" type="checkbox" /> Cobrar ahora con tarjeta en la Point</label>
                <p v-else class="b-charge">Falta conectar la terminal Point para cobrar con tarjeta. <Link v-if="can('settings.edit')" href="/admin/configuration">Conectarla</Link></p>
            </template>
        </BookingForm>
    </div>
</template>
