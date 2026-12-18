<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import { ApiError, getJson } from '@/lib/api';
import { date as formatDate, isoDate } from '@/lib/format';

import type { Category, DayInfo, Slot } from './types';

/**
 * Calendario de disponibilidad. Solo dice si un día (o una hora) está libre u ocupado.
 * - hotel: se toca la entrada y luego la salida.
 * - grooming: se toca el día y después una hora; se pueden agregar varias citas.
 * - daycare: se tocan los días que asistirá.
 */
const props = defineProps<{ category: Category; maxDate: string; limit?: number }>();

const start = defineModel<string | null>('start', { default: null });
const end = defineModel<string | null>('end', { default: null });
const slots = defineModel<Slot[]>('slots', { default: () => [] });

const today = isoDate();
const month = ref((start.value ?? slots.value[0]?.date ?? today).slice(0, 7));
const days = ref<Record<string, DayInfo>>({});
const loading = ref(false);
const error = ref('');
const openDay = ref<string | null>(null);

const weekdays = ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'];

const cells = computed(() => {
    const first = `${month.value}-01`;
    const offset = (new Date(`${first}T12:00:00`).getDay() + 6) % 7;
    const [y, m] = month.value.split('-').map(Number);
    const total = new Date(y, m, 0).getDate();

    return [...Array(offset).fill(null), ...Array.from({ length: total }, (_, i) => `${month.value}-${String(i + 1).padStart(2, '0')}`)] as (string | null)[];
});

const title = computed(() => formatDate(`${month.value}-01`, { month: 'long', year: 'numeric' }));

const move = (step: number) => {
    const [y, m] = month.value.split('-').map(Number);
    const d = new Date(y, m - 1 + step, 1);
    month.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

let requested = '';

const load = async () => {
    const key = `${props.category}|${month.value}`;
    requested = key;
    loading.value = true;
    error.value = '';

    try {
        const from = `${month.value}-01` < today ? today : `${month.value}-01`;
        const last = cells.value[cells.value.length - 1] as string;
        const data = last < today ? {} : await getJson<Record<string, DayInfo>>(`/reservar/disponibilidad?category=${props.category}&from=${from}&to=${last}`);

        // Si mientras tanto se cambió de mes, esta respuesta ya no sirve.
        if (requested === key) {
            // Se conservan los meses ya vistos, para validar estancias que cruzan de mes.
            days.value = { ...days.value, ...data };
        }
    } catch (e) {
        if (requested === key) {
            error.value = e instanceof ApiError ? e.first : 'No se pudo cargar el calendario.';
        }
    } finally {
        if (requested === key) {
            loading.value = false;
        }
    }
};

watch(
    () => props.category,
    () => {
        days.value = {};
        openDay.value = null;
    },
);
watch([month, () => props.category], load, { immediate: true });

const status = (day: string) => days.value[day]?.status;
const range = computed(() => props.category === 'hotel');
const choosingEnd = computed(() => range.value && start.value !== null && end.value === null);

/** Todas las noches entre la entrada y ese día están libres. El día de salida no ocupa noche. */
const reachable = (day: string): boolean => {
    for (let d = start.value as string; d < day; d = isoDate(1, d)) {
        if (status(d) !== 'free') {
            return false;
        }
    }

    return true;
};

const canPick = (day: string): boolean => {
    if (day < today || (day > props.maxDate && !choosingEnd.value)) {
        return false;
    }

    if (choosingEnd.value && day > (start.value as string) && reachable(day)) {
        return true;
    }

    return status(day) === 'free';
};

const has = (day: string) => slots.value.some((s) => s.date === day);

const selected = (day: string): boolean => (range.value ? day === start.value || day === end.value : has(day) || day === openDay.value);

const inside = (day: string): boolean => range.value && !!start.value && !!end.value && day > start.value && day < end.value;

const setSlots = (list: Slot[]) => (slots.value = list.sort((a, b) => a.date.localeCompare(b.date)));

const pick = (day: string) => {
    if (range.value) {
        if (choosingEnd.value && day > (start.value as string) && reachable(day)) {
            end.value = day;
        } else {
            start.value = day;
            end.value = null;
        }

        return;
    }

    if (props.category === 'grooming') {
        openDay.value = day;

        return;
    }

    if (has(day)) {
        setSlots(slots.value.filter((s) => s.date !== day));
    } else {
        // Con el paquete completo, tocar otro día reemplaza al primero.
        const keep = props.limit && slots.value.length >= props.limit ? slots.value.slice(1) : slots.value;
        setSlots([...keep, { date: day, time: null }]);
    }
};

const hours = computed(() => (openDay.value ? Object.entries(days.value[openDay.value]?.hours ?? {}) : []));

const pickHour = (time: string) => {
    const day = openDay.value as string;
    setSlots([...slots.value.filter((s) => s.date !== day), { date: day, time }]);
};

const hourSelected = (time: string) => slots.value.some((s) => s.date === openDay.value && s.time === time);

const describe = (day: string): string => {
    const state = day < today ? 'ya pasó' : canPick(day) ? 'disponible' : status(day) === 'closed' ? 'cerrado' : 'ocupado';

    return `${formatDate(day, { weekday: 'long', day: 'numeric', month: 'long' })}, ${state}`;
};
</script>

<template>
    <div class="cal">
        <div class="cal-head">
            <button type="button" aria-label="Mes anterior" :disabled="month <= today.slice(0, 7)" @click="move(-1)"><ChevronLeft :size="20" /></button>
            <strong aria-live="polite">{{ title }}</strong>
            <button type="button" aria-label="Mes siguiente" :disabled="month >= maxDate.slice(0, 7)" @click="move(1)"><ChevronRight :size="20" /></button>
        </div>

        <p v-if="error" class="b-alert">{{ error }} <button type="button" class="b-remove" @click="load">Reintentar</button></p>

        <div class="cal-grid" :class="{ loading }" :aria-busy="loading">
            <span v-for="w in weekdays" :key="w" class="cal-week">{{ w }}</span>
            <template v-for="(day, i) in cells" :key="day ?? `v${i}`">
                <span v-if="!day" />
                <button
                    v-else
                    type="button"
                    class="cal-day"
                    :class="{ on: selected(day), in: inside(day), full: day >= today && !canPick(day) && status(day) === 'full', today: day === today }"
                    :disabled="!canPick(day)"
                    :aria-pressed="selected(day)"
                    :aria-label="describe(day)"
                    @click="pick(day)"
                >
                    {{ Number(day.slice(8)) }}
                    <small v-if="day >= today && !canPick(day) && status(day) === 'full'">Ocupado</small>
                    <small v-else-if="day >= today && !canPick(day) && status(day) === 'closed'">Cerrado</small>
                </button>
            </template>
        </div>

        <div v-if="category === 'grooming' && openDay" class="cal-hours">
            <p>{{ formatDate(openDay, { weekday: 'long', day: 'numeric', month: 'long' }) }}: elige la hora</p>
            <div class="k-chips">
                <button
                    v-for="[time, free] in hours"
                    :key="time"
                    type="button"
                    class="k-chip"
                    :class="{ on: hourSelected(time), taken: !free }"
                    :disabled="!free"
                    :aria-pressed="hourSelected(time)"
                    @click="pickHour(time)"
                >
                    {{ time }}<small v-if="!free"> Ocupado</small>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cal { display: grid; gap: 12px; max-width: 460px; }
.cal-head { display: flex; align-items: center; justify-content: space-between; color: #4e3c57; }
.cal-head strong::first-letter { text-transform: uppercase; }
.cal-head button { display: inline-flex; width: 40px; height: 40px; align-items: center; justify-content: center; border: 1px solid #d5ccd2; border-radius: 10px; background: #fff; }
.cal-head button:disabled { opacity: 0.35; }
.cal-grid { display: grid; gap: 4px; grid-template-columns: repeat(7, minmax(0, 1fr)); transition: opacity 0.15s; }
.cal-grid.loading { opacity: 0.5; }
.cal-week { padding: 4px 0; color: #6d6473; font-size: 12px; text-align: center; }
.cal-day { position: relative; display: flex; height: 50px; flex-direction: column; align-items: center; justify-content: center; border: 1px solid #cfdfe1; border-radius: 10px; background: #fff; color: #3b2d43; font-size: 15px; font-weight: 600; line-height: 1.15; font-variant-numeric: tabular-nums; }
.cal-day:hover:not(:disabled) { border-color: #4e3c57; }
.cal-day:focus-visible { outline: 3px solid #b16f82; outline-offset: 1px; }
.cal-day:disabled { border-color: transparent; background: transparent; color: #a79fa9; font-weight: 400; cursor: not-allowed; }
.cal-day.full:disabled { background: #ecd5db; color: #7a5360; }
.cal-day small { font-size: 9.5px; font-weight: 600; }
.cal-day.today:not(.on) { box-shadow: inset 0 0 0 1px #70969f; }
.cal-day.in { border-color: #ded3e0; background: #ece4ee; }
.cal-day.on { border-color: #4e3c57; background: #4e3c57; color: #fff; }
.cal-hours { display: grid; gap: 10px; }
.cal-hours p { color: #4e3c57; font-weight: 600; }
.cal-hours p::first-letter { text-transform: uppercase; }
.k-chip.taken { background: #ecd5db; color: #7a5360; opacity: 0.8; cursor: not-allowed; }
.k-chip small { font-size: 11px; }
</style>
