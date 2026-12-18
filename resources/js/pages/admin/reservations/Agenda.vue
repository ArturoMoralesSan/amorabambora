<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

import PageHeader from '@/components/admin/PageHeader.vue';
import { date, isoDate } from '@/lib/format';

const props = defineProps<{ start: string; days: { date: string; entries: any[] }[]; free: { hotel: Record<string, number>; daycare: Record<string, number> } }>();

const go = (day: string) => router.get('/admin/reservations/agenda', { date: day }, { preserveScroll: true });
const today = isoDate();
</script>

<template>
    <Head title="Agenda" />
    <div class="admin-page">
        <PageHeader title="Agenda" :subtitle="`Semana del ${date(start)} al ${date(isoDate(6, start))}`" />

        <div class="k-row" style="margin-bottom: 16px">
            <button type="button" class="admin-btn admin-btn-secondary" aria-label="Semana anterior" @click="go(isoDate(-7, props.start))"><ChevronLeft :size="18" /></button>
            <button type="button" class="admin-btn admin-btn-secondary" @click="go(today)">Hoy</button>
            <button type="button" class="admin-btn admin-btn-secondary" aria-label="Semana siguiente" @click="go(isoDate(7, props.start))"><ChevronRight :size="18" /></button>
            <input type="date" class="k-input" style="max-width: 170px" :value="start" aria-label="Ir a una fecha" @change="go(($event.target as HTMLInputElement).value || today)" />
        </div>

        <div class="k-week">
            <section v-for="d in days" :key="d.date" class="k-day" :class="{ today: d.date === today }">
                <header>
                    {{ date(d.date, { weekday: 'short', day: 'numeric', month: 'short' }) }}
                    <small>Libres: hotel {{ free.hotel[d.date] }}, guardería {{ free.daycare[d.date] }}</small>
                </header>
                <Link v-for="e in d.entries" :key="e.id" :href="`/admin/reservations/${e.reservation_id}`" class="k-entry" :class="[e.category, { pending: e.status === 'pending' }]" :title="`${e.contact} · ${e.status_label}`">
                    <strong>{{ e.time ? `${e.time} ` : '' }}{{ e.pet }}</strong>
                    {{ e.service }}<template v-if="e.arrival"> · llega {{ e.arrival_time }}</template>
                </Link>
                <p v-if="!d.entries.length" class="k-muted">Sin reservaciones</p>
            </section>
        </div>
        <p class="k-muted" style="margin-top: 10px">Azul: estética. Rosa: hotel. Amarillo: guardería. Con borde punteado: falta el pago.</p>
    </div>
</template>
