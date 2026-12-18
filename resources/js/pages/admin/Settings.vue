<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import PageHeader from '@/components/admin/PageHeader.vue';
import { ApiError, postJson } from '@/lib/api';

const props = defineProps<{ values: Record<string, string>; saved: Record<string, boolean>; webhookUrl: string }>();

const form = useForm<Record<string, any>>({ ...props.values, clear: [] });

const days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
const closed = computed(() => String(form.closed_weekdays ?? '').split(',').filter(Boolean));
const toggleDay = (i: number) => {
    const set = new Set(closed.value);

    if (!set.delete(String(i))) {
        set.add(String(i));
    }

    form.closed_weekdays = [...set].sort().join(',');
};

const business: [string, string, string?][] = [
    ['business_name', 'Nombre del negocio'],
    ['tagline', 'Frase corta'],
    ['phone', 'Teléfono'],
    ['whatsapp', 'WhatsApp'],
    ['email', 'Correo', 'email'],
    ['hours', 'Horario'],
    ['address', 'Dirección'],
    ['maps_url', 'Enlace de Google Maps', 'url'],
    ['facebook', 'Facebook', 'url'],
    ['instagram', 'Instagram', 'url'],
    ['tiktok', 'TikTok', 'url'],
];

const capacity: [string, string, string, string?][] = [
    ['hotel_capacity', 'Mascotas por noche en el hotel', 'number'],
    ['daycare_capacity', 'Mascotas por día en guardería', 'number'],
    ['grooming_capacity', 'Citas de estética a la misma hora', 'number', 'Normalmente, cuántos estilistas tienes.'],
    ['grooming_interval', 'Minutos por cita de estética', 'number'],
    ['grooming_start', 'Primera cita', 'time'],
    ['grooming_end', 'Cierre de estética', 'time'],
    ['checkin_time', 'Hotel: hora de entrada', 'time'],
    ['checkout_time', 'Hotel: hora de salida', 'time'],
    ['hold_minutes', 'Minutos para pagar en línea', 'number', 'Después se libera el lugar.'],
    ['max_days_ahead', 'Días de anticipación máxima', 'number'],
];

const secrets: [string, string, string][] = [
    ['mp_access_token', 'Access Token (pagos en línea)', 'Mercado Pago Developers → Tus integraciones → Credenciales de producción.'],
    ['mp_webhook_secret', 'Clave secreta de webhooks', 'Se genera al registrar el webhook en tu aplicación.'],
    ['point_access_token', 'Access Token de la aplicación Point', 'Solo si usas otra aplicación para la terminal; si no, déjalo vacío.'],
    ['point_webhook_secret', 'Clave secreta de webhooks de Point', 'Solo si usas otra aplicación.'],
];

const submit = () =>
    form.put('/admin/configuration', {
        preserveScroll: true,
        onSuccess: () => {
            secrets.forEach(([key]) => (form[key] = ''));
            form.clear = [];
        },
    });

/* ---------- Terminal ---------- */

const terminals = ref<{ id: string; mode: string | null }[] | null>(null);
const busy = ref(false);

const run = async (action: () => Promise<void>) => {
    busy.value = true;

    try {
        await action();
    } catch (e) {
        toast.error(e instanceof ApiError ? e.first : 'No se pudo conectar.');
    } finally {
        busy.value = false;
    }
};

const find = () => run(async () => void (terminals.value = (await postJson<{ terminals: { id: string; mode: string | null }[] }>('/admin/configuration/terminals')).terminals));

const use = (id: string) =>
    run(async () => {
        await postJson('/admin/configuration/terminal', { id });
        form.point_terminal_id = id;
        toast.success('Terminal lista. Reiníciala para que tome el cambio.');
    });
</script>

<template>
    <Head title="Configuración" />
    <div class="admin-page">
        <PageHeader title="Configuración" />
        <form class="k-stack" style="max-width: 900px" @submit.prevent="submit">
            <section class="k-card">
                <h2>Negocio</h2>
                <div class="k-fields">
                    <label v-for="[key, label, type] in business" :key="key" class="k-field">
                        <span>{{ label }}</span><input v-model="form[key]" :type="type ?? 'text'" class="k-input" />
                        <small v-if="form.errors[key]" class="k-error">{{ form.errors[key] }}</small>
                    </label>
                </div>
            </section>

            <section class="k-card k-stack">
                <h2 style="margin: 0">Cupo y horarios</h2>
                <div class="k-fields">
                    <label v-for="[key, label, type, help] in capacity" :key="key" class="k-field">
                        <span>{{ label }}</span><input v-model="form[key]" :type="type" min="0" class="k-input" required />
                        <small v-if="help">{{ help }}</small>
                        <small v-if="form.errors[key]" class="k-error">{{ form.errors[key] }}</small>
                    </label>
                </div>
                <div class="k-field">
                    <span>Días de descanso (estética y guardería; el hotel recibe todos los días)</span>
                    <div class="k-chips">
                        <button v-for="(d, i) in days" :key="d" type="button" class="k-chip" :class="{ on: closed.includes(String(i)) }" :aria-pressed="closed.includes(String(i))" @click="toggleDay(i)">{{ d }}</button>
                    </div>
                </div>
                <label class="k-field">
                    <span>Fechas cerradas</span>
                    <textarea v-model="form.blocked_dates" class="k-input" placeholder="2026-12-25, 2027-01-01" />
                    <small>Formato año-mes-día, separadas por coma. Cierran los tres servicios.</small>
                    <small v-if="form.errors.blocked_dates" class="k-error">{{ form.errors.blocked_dates }}</small>
                </label>
            </section>

            <section class="k-card k-stack">
                <h2 style="margin: 0">Mercado Pago</h2>
                <p class="k-muted">Las credenciales se guardan cifradas y no se vuelven a mostrar.</p>
                <div class="k-fields">
                    <label v-for="[key, label, help] in secrets" :key="key" class="k-field">
                        <span>{{ label }} <b v-if="saved[key]" class="badge badge-green">Guardada</b></span>
                        <input v-model="form[key]" type="password" autocomplete="new-password" class="k-input" :placeholder="saved[key] ? 'Escribe para reemplazarla' : ''" />
                        <small>{{ help }}</small>
                        <span v-if="saved[key]" class="k-row k-muted"><input v-model="form.clear" type="checkbox" :value="key" /> Borrar al guardar</span>
                    </label>
                </div>
                <label class="k-field"><span>Dirección para los webhooks</span><input :value="webhookUrl" readonly class="k-input" @focus="($event.target as HTMLInputElement).select()" /><small>Regístrala en tu aplicación con los eventos “Pagos” y “Order (Mercado Pago)”. Debe empezar con https.</small></label>

                <div class="k-field">
                    <span>Terminal Point</span>
                    <p v-if="form.point_terminal_id" class="k-notice ok">En uso: {{ form.point_terminal_id }}</p>
                    <div><button type="button" class="admin-btn admin-btn-secondary" :disabled="busy" @click="find">{{ busy ? 'Consultando…' : 'Buscar mis terminales' }}</button></div>
                    <small>Guarda antes el Access Token.</small>
                    <p v-if="terminals && !terminals.length" class="k-notice">No hay terminales en esta cuenta. Vincula la Point desde la app de Mercado Pago.</p>
                    <div v-for="t in terminals ?? []" :key="t.id" class="k-between">
                        <span>{{ t.id }}</span>
                        <button type="button" class="admin-btn admin-btn-primary" :disabled="busy" @click="use(t.id)">Usar esta</button>
                    </div>
                </div>
            </section>

            <div><button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">{{ form.processing ? 'Guardando…' : 'Guardar configuración' }}</button></div>
        </form>
    </div>
</template>
