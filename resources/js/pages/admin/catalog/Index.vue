<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Edit, Eye, Plus, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { useCan } from '@/composables/useCan';
import { confirmAction } from '@/lib/confirm';
import { image, money } from '@/lib/format';

type Row = Record<string, any>;

const props = defineProps<{
    meta: { module: string; title: string; subtitle: string; createLabel: string };
    columns: { key: string; label: string; type?: string }[];
    rows: any;
    search: string;
}>();

const can = useCan();
const search = ref(props.search);
const url = computed(() => `/admin/${props.meta.module}`);

const remove = async (row: Row) => {
    if (await confirmAction('¿Eliminar?', `Se eliminará “${row.name ?? row.title ?? row.code}”. No se puede deshacer.`, 'Eliminar')) {
        router.delete(`${url.value}/${row.id}`, { preserveScroll: true });
    }
};

const actions = computed(() => [
    ...(props.meta.module === 'customers' ? [{ key: 'show', label: 'Ver', icon: Eye, href: (r: Row) => `${url.value}/${r.id}` }] : []),
    ...(can(`${props.meta.module}.edit`) ? [{ key: 'edit', label: 'Editar', icon: Edit, class: 'action-btn-edit', href: (r: Row) => `${url.value}/${r.id}/edit` }] : []),
    ...(can(`${props.meta.module}.delete`) ? [{ key: 'delete', label: 'Eliminar', icon: Trash2, class: 'action-btn-delete', onClick: remove }] : []),
]);

const header = computed(() => (can(`${props.meta.module}.create`) ? [{ label: props.meta.createLabel, href: `${url.value}/create`, icon: Plus }] : []));
</script>

<template>
    <Head :title="meta.title" />
    <div class="admin-page">
        <PageHeader :title="meta.title" :subtitle="meta.subtitle" :actions="header" />
        <DataTable
            v-model:search="search"
            :columns="columns"
            :pagination="rows"
            :actions="actions"
            :search-icon="Search"
            empty-title="Todavía no hay registros"
            empty-description="Agrega el primero con el botón de arriba."
            @search="router.get(url, { search: search || undefined }, { preserveState: true, replace: true })"
        >
            <template v-for="c in columns.filter((c) => c.type)" :key="c.key" #[`cell-${c.key}`]="{ row, value }">
                <img v-if="c.type === 'image'" loading="lazy" decoding="async" :src="image(value)" alt="" class="k-thumb" />
                <span v-else-if="c.type === 'active'" class="badge" :class="value ? 'badge-green' : 'badge-red'">{{ value ? 'Activo' : 'Inactivo' }}</span>
                <span v-else-if="c.type === 'money'" class="k-num">{{ money(value) }}</span>
                <span v-else-if="c.type === 'stock'" class="k-num">
                    <template v-if="!row.track_stock">No aplica</template>
                    <span v-else class="badge" :class="value <= row.min_stock ? 'badge-red' : 'badge-green'">{{ value }}</span>
                </span>
            </template>
        </DataTable>
    </div>
</template>
