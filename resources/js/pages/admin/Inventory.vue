<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { useCan } from '@/composables/useCan';
import { dateTime } from '@/lib/format';

const props = defineProps<{ products: { id: number; name: string; stock: number; min_stock: number }[]; movements: any; types: Record<string, string>; product: number | null }>();

const can = useCan();
const form = useForm<{ product_id: number | null; type: string; quantity: number | null; note: string }>({ product_id: props.product, type: 'entry', quantity: null, note: '' });
const current = computed(() => props.products.find((p) => p.id === form.product_id));

const submit = () => form.post('/admin/inventory', { preserveScroll: true, onSuccess: () => form.reset('quantity', 'note') });

const columns = [
    { key: 'created_at', label: 'Fecha', value: (m: any) => dateTime(m.created_at) },
    { key: 'product.name', label: 'Producto' },
    { key: 'type', label: 'Movimiento', value: (m: any) => props.types[m.type] },
    { key: 'quantity', label: 'Cantidad', value: (m: any) => (m.quantity > 0 ? `+${m.quantity}` : m.quantity) },
    { key: 'stock_after', label: 'Quedó en' },
    { key: 'user', label: 'Usuario', value: (m: any) => m.user?.name ?? 'Sitio' },
    { key: 'note', label: 'Nota' },
];
</script>

<template>
    <Head title="Inventario" />
    <div class="admin-page k-stack">
        <PageHeader title="Inventario" subtitle="Entradas, ajustes y mermas. Las ventas se descuentan solas." style="margin-bottom: 0" />

        <form v-if="can('inventory.edit')" class="k-card k-stack" @submit.prevent="submit">
            <div class="k-chips">
                <button v-for="[key, label] in [['entry', 'Entrada'], ['adjust', 'Ajuste por conteo'], ['waste', 'Merma']]" :key="key" type="button" class="k-chip" :class="{ on: form.type === key }" @click="form.type = key">{{ label }}</button>
            </div>
            <div class="k-fields">
                <label class="k-field">
                    <span>Producto</span>
                    <select v-model="form.product_id" class="k-input" required>
                        <option :value="null" disabled>Elige un producto</option>
                        <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }} ({{ p.stock }})</option>
                    </select>
                    <small v-if="current">Hay {{ current.stock }} ahora.</small>
                </label>
                <label class="k-field">
                    <span>{{ form.type === 'adjust' ? '¿Cuántos hay realmente?' : 'Cantidad' }}</span>
                    <input v-model.number="form.quantity" type="number" min="0" step="1" class="k-input" required />
                </label>
                <label class="k-field wide"><span>Nota (opcional)</span><input v-model="form.note" class="k-input" maxlength="255" /></label>
            </div>
            <p v-for="e in form.errors" :key="e" class="k-error">{{ e }}</p>
            <div><button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">Guardar movimiento</button></div>
        </form>

        <label class="k-field" style="max-width: 320px">
            <span>Ver movimientos de</span>
            <select class="k-input" :value="product ?? ''" @change="router.get('/admin/inventory', { product: ($event.target as HTMLSelectElement).value || undefined }, { preserveScroll: true })">
                <option value="">Todos los productos</option>
                <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
        </label>
        <DataTable :columns="columns" :pagination="movements" counter-label="movimientos" empty-title="Sin movimientos" empty-description="Registra la primera entrada." />
    </div>
</template>
