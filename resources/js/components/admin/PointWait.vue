<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

import { ApiError, postJson } from '@/lib/api';

/** Espera a que el cliente pague en la terminal y avisa el resultado. */
const props = defineProps<{ paymentId: number }>();
const emit = defineEmits<{ done: [status: string, detail: string | null] }>();

type Result = { status: string; detail: string | null; error: string | null };

const error = ref('');
const cancelling = ref(false);
let timer: number | undefined;
let finished = false;

const handle = (r: Result) => {
    error.value = r.error ?? '';

    if (r.status !== 'pending' && !finished) {
        finished = true;
        emit('done', r.status, r.detail);
    }
};

const poll = async () => {
    try {
        handle(await postJson<Result>(`/admin/payments/${props.paymentId}/sync`));
    } catch (e) {
        error.value = e instanceof ApiError ? e.first : '';
    }

    if (!finished) {
        timer = window.setTimeout(poll, 3000);
    }
};

const cancel = async () => {
    cancelling.value = true;

    try {
        handle(await postJson<Result>(`/admin/payments/${props.paymentId}/cancel`));
    } catch (e) {
        error.value = e instanceof ApiError ? e.first : 'No se pudo cancelar.';
    } finally {
        cancelling.value = false;
    }
};

onMounted(() => (timer = window.setTimeout(poll, 2000)));
onBeforeUnmount(() => {
    finished = true;
    window.clearTimeout(timer);
});
</script>

<template>
    <div class="k-stack" role="status">
        <p class="k-notice">Cobro enviado a la terminal. Pide al cliente que acerque o inserte su tarjeta.</p>
        <p v-if="error" class="k-error">{{ error }}</p>
        <button type="button" class="admin-btn admin-btn-secondary" :disabled="cancelling" @click="cancel">{{ cancelling ? 'Cancelando…' : 'Cancelar cobro' }}</button>
    </div>
</template>
