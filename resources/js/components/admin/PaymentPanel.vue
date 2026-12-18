<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Banknote, Check, CreditCard, Landmark } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import { useCan } from '@/composables/useCan';
import { money } from '@/lib/format';

export type PaymentParts = { cash: number; transfer: number; card: number };

/** Cobro en el panel: tarjeta con la Point, efectivo y transferencia; se pueden juntar varias. */
const props = defineProps<{ total: number; pointReady: boolean; busy: boolean; disabled?: boolean }>();
const emit = defineEmits<{ pay: [parts: PaymentParts] }>();

const can = useCan();

type Method = keyof PaymentParts;
const options: [Method, string][] = [['card', 'Tarjeta'], ['cash', 'Efectivo'], ['transfer', 'Transferencia']];
const icons = { card: CreditCard, cash: Banknote, transfer: Landmark };
const names = Object.fromEntries(options) as Record<Method, string>;

/** Se marcan una o varias; siempre queda al menos una. */
const chosen = ref<Method[]>([props.pointReady ? 'card' : 'cash']);
const amounts = ref<Record<Method, number | ''>>({ cash: '', transfer: '', card: '' });
const received = ref<number | ''>('');

const clear = () => {
    amounts.value = { cash: '', transfer: '', card: '' };
    received.value = '';
};
watch(() => props.total, clear);

const toggle = (method: Method, event: Event) => {
    if (!chosen.value.includes(method)) {
        chosen.value.push(method);
    } else if (chosen.value.length > 1) {
        chosen.value = chosen.value.filter((m) => m !== method);
        amounts.value[method] = '';
    }

    // Si era la única, la casilla se queda marcada.
    (event.target as HTMLInputElement).checked = chosen.value.includes(method);
};

const cents = (n: number) => Math.round(n * 100) / 100;

/** Con varias formas, una cubre sola lo que falte: la tarjeta o, si no está, la transferencia. */
const rest = computed<Method>(() => (['card', 'transfer', 'cash'] as Method[]).find((m) => chosen.value.includes(m))!);
const typed = computed(() => options.map(([key]) => key).filter((m) => chosen.value.includes(m) && m !== rest.value));

const parts = computed<PaymentParts>(() => {
    const result: PaymentParts = { cash: 0, transfer: 0, card: 0 };
    typed.value.forEach((m) => (result[m] = cents(Number(amounts.value[m]) || 0)));
    result[rest.value] = cents(props.total - result.cash - result.transfer - result.card);

    return result;
});

// Si cambia lo que va en efectivo, lo recibido se captura de nuevo.
watch(() => parts.value.cash, () => (received.value = ''));

const change = computed(() => (received.value === '' ? null : cents(Number(received.value) - parts.value.cash)));

/** Billetes con los que podría pagar, para no teclear. */
const bills = computed(() => {
    const due = parts.value.cash;
    const next = [Math.ceil(due / 50) * 50, Math.ceil(due / 100) * 100, 200, Math.ceil(due / 500) * 500, 1000].filter((b) => b > due);

    return [...new Set(next)].sort((a, b) => a - b).slice(0, 3);
});

const problem = computed(() => {
    if (props.total <= 0) {
        return '';
    }

    if (parts.value[rest.value] < 0) {
        return `Te pasaste por ${money(-parts.value[rest.value])}.`;
    }

    const empty = typed.value.find((m) => parts.value[m] <= 0);

    if (empty) {
        return `Escribe cuánto paga con ${names[empty].toLowerCase()}.`;
    }

    if (parts.value[rest.value] === 0) {
        return `Ya está cubierto el total; desmarca ${names[rest.value].toLowerCase()} o baja otro importe.`;
    }

    if (change.value !== null && parts.value.cash > 0 && change.value < 0) {
        return `Faltan ${money(-change.value)} en efectivo.`;
    }

    return '';
});

const needsPoint = computed(() => props.total > 0 && chosen.value.includes('card') && !props.pointReady);

const label = computed(() => {
    if (props.busy) {
        return parts.value.card > 0 ? 'Enviando a la terminal…' : 'Registrando…';
    }

    if (props.total <= 0) {
        return 'Registrar sin cargo';
    }

    return parts.value.card > 0 ? `Cobrar ${money(parts.value.card)} con Point` : `Registrar pago de ${money(props.total)}`;
});
</script>

<template>
    <form class="k-stack" @submit.prevent="emit('pay', parts)">
        <template v-if="total > 0">
            <fieldset class="k-pay">
                <legend>¿Cómo paga? <small>Puedes elegir varias</small></legend>
                <label v-for="[key, name] in options" :key="key" :class="{ on: chosen.includes(key) }">
                    <input type="checkbox" class="sr-only" :checked="chosen.includes(key)" @change="toggle(key, $event)" />
                    <Check v-if="chosen.includes(key)" class="k-pay-check" :size="12" :stroke-width="3.5" />
                    <component :is="icons[key]" :size="22" :stroke-width="1.7" />
                    {{ name }}
                </label>
            </fieldset>

            <div v-if="chosen.length > 1" class="k-split-pay">
                <label v-for="m in typed" :key="m">
                    <component :is="icons[m]" :size="17" />
                    <span>{{ names[m] }}</span>
                    <span class="k-amount">$<input v-model="amounts[m]" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00" /></span>
                </label>
                <div>
                    <component :is="icons[rest]" :size="17" />
                    <span>{{ names[rest] }} <small>el resto</small></span>
                    <b class="k-num">{{ money(Math.max(0, parts[rest])) }}</b>
                </div>
            </div>

            <div v-if="parts.cash > 0 && !problem.startsWith('Te pasaste')" class="k-change">
                <label for="k-received">Recibe en efectivo <small>opcional</small></label>
                <div class="k-change-row">
                    <span class="k-amount">$<input id="k-received" v-model="received" type="number" min="0" step="0.01" inputmode="decimal" :placeholder="parts.cash.toFixed(2)" /></span>
                    <button v-for="b in bills" :key="b" type="button" :class="{ on: received === b }" @click="received = b">${{ b }}</button>
                </div>
                <p v-if="change !== null && change >= 0"><span>Cambio</span><b class="k-num">{{ money(change) }}</b></p>
            </div>

            <p v-if="parts.transfer > 0" class="k-muted">Antes de cobrar, confirma en tu banco que la transferencia ya llegó.</p>
            <p v-if="needsPoint" class="k-notice">Falta conectar la terminal Point para cobrar con tarjeta. <Link v-if="can('settings.edit')" href="/admin/configuration">Conectarla</Link></p>
            <p v-if="problem && !needsPoint" class="k-error" role="status">{{ problem }}</p>
        </template>

        <button v-if="!needsPoint" type="submit" class="admin-btn admin-btn-primary" :disabled="busy || disabled || !!problem">{{ label }}</button>
    </form>
</template>
