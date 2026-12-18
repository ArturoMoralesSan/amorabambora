<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import EmptyState from '@/components/admin/EmptyState.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PaymentPanel from '@/components/admin/PaymentPanel.vue';
import type { PaymentParts } from '@/components/admin/PaymentPanel.vue';
import PointWait from '@/components/admin/PointWait.vue';
import { ApiError, postJson } from '@/lib/api';
import { date, image, money } from '@/lib/format';

type Product = { id: number; category: string; name: string; sku: string | null; image: string | null; price: number; track_stock: boolean; stock: number };
type Quote = { lines: { product_id: number; discount: number; offer_name: string | null; total: number }[]; discount: number; coupon: string | null; coupon_discount: number; total: number };
type Sale = { id: number; folio: string; total: number };
type Payment = { id: number; status: string; detail: string | null; amount: number; method: string };

const props = defineProps<{
    products: Product[];
    reservations: { id: number; code: string; contact_name: string; total: number; starts_on: string }[];
    pointReady: boolean;
}>();

const search = ref('');
const category = ref('');
const searchBox = ref<HTMLInputElement | null>(null);
const categories = computed(() => [...new Set(props.products.map((p) => p.category))]);

const plain = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const shown = computed(() => {
    const q = plain(search.value.trim());

    return props.products.filter((p) => (!category.value || p.category === category.value) && (!q || plain(`${p.name} ${p.sku ?? ''}`).includes(q)));
});

/* ---------- Carrito ---------- */

const cart = reactive(new Map<number, number>());
const items = computed(() => [...cart].map(([id, quantity]) => ({ id, quantity })));
const lines = computed(() => items.value.map((i) => ({ ...i, product: props.products.find((p) => p.id === i.id)!, quote: quote.value?.lines.find((l) => l.product_id === i.id) })).filter((l) => l.product));

const quote = ref<Quote | null>(null);
const coupon = ref('');
const applied = ref('');
const error = ref('');
let turn = 0;

const add = (p: Product, step = 1) => {
    const quantity = (cart.get(p.id) ?? 0) + step;

    if (quantity <= 0) {
        cart.delete(p.id);
    } else if (p.track_stock && quantity > p.stock) {
        toast.warning(`Solo hay ${p.stock} de ${p.name}.`);
    } else {
        cart.set(p.id, quantity);
    }
};

/** El lector de código de barras escribe la clave y manda Enter. */
const scan = () => {
    const code = search.value.trim().toLowerCase();
    const product = props.products.find((p) => p.sku?.toLowerCase() === code) ?? (shown.value.length === 1 ? shown.value[0] : undefined);

    if (product) {
        add(product);
        search.value = '';
    } else if (code) {
        toast.warning('No se encontró ese producto.');
    }
};

const refresh = async () => {
    const mine = ++turn;
    quote.value = null;

    if (!cart.size) {
        return;
    }

    try {
        const data = await postJson<Quote>('/admin/pos/quote', { items: items.value, coupon: applied.value || null });

        if (mine === turn) {
            quote.value = data;
            error.value = '';
        }
    } catch (e) {
        if (mine !== turn) {
            return;
        }

        error.value = e instanceof ApiError ? e.first : 'No se pudo calcular el total.';

        if (applied.value && e instanceof ApiError && e.errors.coupon) {
            toast.error(error.value);
            applied.value = '';
        }
    }
};

watch([items, applied], refresh);

/* ---------- Cobro ---------- */

const busy = ref(false);
const pending = ref<{ sale: Sale; payment: Payment } | null>(null);
const finished = ref<{ sale: Sale; payment: Payment } | null>(null);

const complete = (sale: Sale, payment: Payment) => {
    cart.clear();
    coupon.value = '';
    applied.value = '';
    pending.value = null;
    finished.value = { sale, payment };
    router.reload({ only: ['products', 'reservations'] });
};

const pay = async (parts: PaymentParts) => {
    busy.value = true;
    error.value = '';

    try {
        const result = await postJson<{ sale: Sale; payment: Payment }>('/admin/pos', { items: items.value, coupon: applied.value || null, parts });

        if (result.payment.status === 'approved') {
            complete(result.sale, result.payment);
        } else if (result.payment.status === 'pending') {
            pending.value = result;
        } else {
            error.value = result.payment.detail ?? 'No se pudo cobrar.';
        }
    } catch (e) {
        error.value = e instanceof ApiError ? e.first : 'No se pudo cobrar.';
        router.reload({ only: ['products'] });
    } finally {
        busy.value = false;
    }
};

const pointDone = (status: string, detail: string | null) => {
    const { sale, payment } = pending.value!;

    if (status === 'approved') {
        complete(sale, payment);
    } else {
        pending.value = null;
        error.value = detail ?? 'El cobro no se completó. Puedes intentarlo otra vez.';
        router.reload({ only: ['products'] });
    }
};

const ticket = (id: number) => window.open(`/admin/sales/${id}/ticket`, '_blank', 'width=420,height=680');

const fresh = () => {
    finished.value = null;
    nextTick(() => searchBox.value?.focus());
};
</script>

<template>
    <Head title="Punto de venta" />
    <div class="admin-page">
        <PageHeader title="Punto de venta" />

        <div class="k-pos">
            <div class="k-stack">
                <form class="k-row" @submit.prevent="scan">
                    <input ref="searchBox" v-model="search" type="search" class="k-input" style="max-width: 360px" placeholder="Busca o escanea un producto" aria-label="Buscar producto" autofocus />
                </form>
                <div class="k-chips">
                    <button type="button" class="k-chip" :class="{ on: !category }" @click="category = ''">Todo</button>
                    <button v-for="c in categories" :key="c" type="button" class="k-chip" :class="{ on: category === c }" @click="category = c">{{ c }}</button>
                </div>

                <div v-if="shown.length" class="k-products">
                    <button v-for="p in shown" :key="p.id" type="button" class="k-product" :class="{ picked: cart.has(p.id) }" :disabled="!!pending || (p.track_stock && p.stock <= 0)" @click="add(p)">
                        <span v-if="cart.has(p.id)" :key="cart.get(p.id)" class="k-count">{{ cart.get(p.id) }}<span class="sr-only"> en la venta</span></span>
                        <img loading="lazy" decoding="async" :src="image(p.image, 'images/productos.png')" alt="" />
                        <b>{{ p.name }}</b>
                        <span>{{ money(p.price) }}</span>
                        <small v-if="p.track_stock">{{ p.stock > 0 ? `Quedan ${p.stock}` : 'Agotado' }}</small>
                    </button>
                </div>
                <EmptyState v-else text="Sin resultados" sub="Prueba con otro nombre o categoría." />

                <section v-if="reservations.length" class="k-card">
                    <h2>Reservaciones por cobrar</h2>
                    <div class="k-scroll">
                        <table class="k-table">
                            <tbody>
                                <tr v-for="r in reservations" :key="r.id">
                                    <td><Link :href="`/admin/reservations/${r.id}`">{{ r.code }}</Link></td>
                                    <td>{{ r.contact_name }}</td>
                                    <td>{{ date(r.starts_on) }}</td>
                                    <td class="num">{{ money(r.total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside class="k-card k-cart k-stack">
                <template v-if="finished">
                    <h2>Venta {{ finished.sale.folio }} cobrada</h2>
                    <p class="k-total">{{ money(finished.sale.total) }}</p>
                    <button type="button" class="admin-btn admin-btn-secondary" @click="ticket(finished.sale.id)">Imprimir ticket</button>
                    <button type="button" class="admin-btn admin-btn-primary" @click="fresh">Nueva venta</button>
                </template>

                <template v-else>
                    <h2 style="margin: 0">Venta</h2>
                    <EmptyState v-if="!lines.length" text="Sin productos" sub="Toca un producto para agregarlo." />
                    <table v-else class="k-table">
                        <tbody>
                            <tr v-for="l in lines" :key="l.id">
                                <td style="padding-left: 0">
                                    <b>{{ l.product.name }}</b>
                                    <span v-if="l.quote?.offer_name" class="k-muted"><br />{{ l.quote.offer_name }}: −{{ money(l.quote.discount) }}</span>
                                    <div v-if="!pending" class="k-qty" style="margin-top: 6px">
                                        <button type="button" :aria-label="`Quitar uno de ${l.product.name}`" @click="add(l.product, -1)">−</button>
                                        <b>{{ l.quantity }}</b>
                                        <button type="button" :aria-label="`Agregar uno de ${l.product.name}`" @click="add(l.product)">+</button>
                                        <button type="button" :aria-label="`Eliminar ${l.product.name}`" @click="cart.delete(l.id)"><Trash2 :size="14" style="margin: auto" /></button>
                                    </div>
                                    <span v-else class="k-muted"> × {{ l.quantity }}</span>
                                </td>
                                <td class="num" style="padding-right: 0">{{ money(l.quote?.total ?? l.product.price * l.quantity) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <template v-if="lines.length">
                        <div v-if="quote?.coupon" class="k-between">
                            <span>Cupón {{ quote.coupon }} <button type="button" class="b-remove" @click="applied = ''">quitar</button></span>
                            <span>−{{ money(quote.coupon_discount) }}</span>
                        </div>
                        <div v-else-if="!pending" class="k-row" style="flex-wrap: nowrap">
                            <input v-model="coupon" class="k-input" placeholder="Cupón" aria-label="Cupón" @keydown.enter.prevent="applied = coupon.trim().toUpperCase()" />
                            <button type="button" class="k-chip" :disabled="!coupon.trim()" @click="applied = coupon.trim().toUpperCase()">Aplicar</button>
                        </div>
                        <div class="k-between"><b>Total</b><span class="k-total">{{ quote ? money(quote.total) : '…' }}</span></div>
                    </template>

                    <p v-if="error" class="k-notice bad" role="alert">{{ error }}</p>
                    <PointWait v-if="pending" :key="pending.payment.id" :payment-id="pending.payment.id" @done="pointDone" />
                    <PaymentPanel v-else-if="lines.length" :total="quote?.total ?? 0" :point-ready="pointReady" :busy="busy" :disabled="!quote" @pay="pay" />
                </template>
            </aside>
        </div>
    </div>
</template>
