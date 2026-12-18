<script setup lang="ts">
import { Minus, Plus } from 'lucide-vue-next';
import { computed, onMounted, reactive, ref, watch } from 'vue';

import { ApiError, getJson, postJson } from '@/lib/api';
import { date, money } from '@/lib/format';

import BookingCalendar from './BookingCalendar.vue';
import type { BookingItem, BookingOptions, BookingPet, Category, Quote } from './types';

/** Formulario de reservación: lo usan el sitio (sin cuenta) y el panel. */
const props = defineProps<{ booking: BookingOptions; admin?: boolean; area?: string; submitLabel: string; send: (payload: unknown) => Promise<void>; notice?: string; blocked?: boolean }>();

let next = 1;
const newItem = (category: Category): BookingItem => ({
    key: next++,
    category,
    service_id: props.booking.services.filter((s) => s.category === category).length === 1 ? props.booking.services.find((s) => s.category === category)!.id : null,
    starts_on: null,
    ends_on: null,
    arrival_time: category === 'hotel' ? props.booking.checkin : null,
    slots: [],
});
const newPet = (): BookingPet => ({ key: next++, name: '', breed: '', size: '', long_hair: false, notes: '', items: [] });

const areas = computed(() => Object.keys(props.booking.categories).filter((c) => props.booking.services.some((s) => s.category === c)) as Category[]);

const pets = reactive<BookingPet[]>([newPet()]);
const products = reactive<Record<number, number>>({});
const contact = reactive({ name: '', phone: '', email: '' });
const notes = ref('');
const coupon = ref('');
const couponApplied = ref('');

onMounted(() => {
    if (areas.value.includes(props.area as Category)) {
        pets[0].items.push(newItem(props.area as Category));
    }
});

const servicesOf = (category: Category) => props.booking.services.filter((s) => s.category === category);
const service = (item: BookingItem) => props.booking.services.find((s) => s.id === item.service_id);

const priceOf = (id: number | null, pet: BookingPet): number | undefined => {
    const prices = props.booking.services.find((s) => s.id === id)?.prices.filter((p) => p.size === pet.size) ?? [];

    return (prices.find((p) => p.long_hair === pet.long_hair) ?? prices.find((p) => !p.long_hair))?.price;
};

/** Horas de llegada al hotel, entre la de entrada y la de salida. */
const arrivals = computed(() => {
    const [from, to] = [props.booking.checkin, props.booking.checkout].map((t) => Number(t.slice(0, 2)));

    return Array.from({ length: Math.max(1, to - from + 1) }, (_, i) => `${String(from + i).padStart(2, '0')}:00`);
});

/** Qué falta por llenar; vacío cuando ya se puede cotizar. */
const missing = computed(() => {
    for (const [i, pet] of pets.entries()) {
        const who = pet.name.trim() || `la mascota ${i + 1}`;

        if (!pet.name.trim()) {
            return 'Escribe el nombre de tu mascota.';
        }

        if (!pet.size) {
            return `Elige el tamaño de ${who}.`;
        }

        if (!pet.items.length) {
            return `Elige un servicio para ${who}.`;
        }

        for (const item of pet.items) {
            const s = service(item);

            if (!s) {
                return `Elige el servicio de ${props.booking.categories[item.category].toLowerCase()} para ${who}.`;
            }

            if (item.category === 'hotel' && !(item.starts_on && item.ends_on)) {
                return item.starts_on ? 'Toca en el calendario el día de salida.' : 'Toca en el calendario el día de entrada.';
            }

            if (item.category !== 'hotel' && !item.slots.length) {
                return item.category === 'grooming' ? 'Elige en el calendario el día y la hora.' : 'Elige en el calendario los días.';
            }

            if (item.category === 'daycare' && s.sessions > 1 && item.slots.length !== s.sessions) {
                return `Elige ${s.sessions} días de la misma semana para ${s.name.toLowerCase()}.`;
            }
        }
    }

    return '';
});

const payload = () => ({
    contact: { ...contact, email: contact.email.trim() || null },
    notes: notes.value || null,
    pets: pets.map(({ name, breed, size, long_hair, notes: petNotes }) => ({ name, breed, size, long_hair, notes: petNotes })),
    items: pets.flatMap((pet, index) =>
        pet.items.map(({ service_id, starts_on, ends_on, arrival_time, slots }) => ({ pet: index, service_id, starts_on, ends_on, arrival_time, slots })),
    ),
    products: Object.entries(products)
        .filter(([, quantity]) => quantity > 0)
        .map(([id, quantity]) => ({ id: Number(id), quantity })),
    coupon: couponApplied.value || null,
});

/* ---------- Total en vivo ---------- */

const quote = ref<Quote | null>(null);
const quoteError = ref('');
const couponError = ref('');
const quoting = ref(false);
let turn = 0;

const refresh = async () => {
    const mine = ++turn;

    if (missing.value) {
        quote.value = null;
        quoteError.value = '';
        quoting.value = false;

        return;
    }

    quoting.value = true;

    try {
        const data = await postJson<Quote>('/reservar/cotizar', payload());

        if (mine === turn) {
            quote.value = data;
            quoteError.value = '';
        }
    } catch (e) {
        if (mine !== turn) {
            return;
        }

        if (e instanceof ApiError && e.errors.coupon) {
            couponError.value = e.errors.coupon[0];
            couponApplied.value = ''; // Se vuelve a cotizar sin el cupón.

            return;
        }

        quote.value = null;
        quoteError.value = e instanceof ApiError ? e.first : 'No se pudo calcular el total.';
    } finally {
        if (mine === turn) {
            quoting.value = false;
        }
    }
};

let timer: number | undefined;
watch([pets, products, couponApplied], () => {
    quoting.value = !missing.value;
    window.clearTimeout(timer);
    timer = window.setTimeout(refresh, 350);
});

const applyCoupon = () => {
    couponError.value = '';
    couponApplied.value = coupon.value.trim().toUpperCase();
};

const removeCoupon = () => {
    coupon.value = '';
    couponApplied.value = '';
};

/* ---------- Enviar ---------- */

const sending = ref(false);
const submitError = ref('');

const submit = async () => {
    if (sending.value || !quote.value) {
        return;
    }

    sending.value = true;
    submitError.value = '';

    try {
        await props.send(payload());
    } catch (e) {
        submitError.value = e instanceof ApiError ? e.first : 'No se pudo guardar la reservación. Intenta de nuevo.';
        refresh();
    } finally {
        sending.value = false;
    }
};

/* ---------- Clientes registrados (solo panel) ---------- */

type Found = { id: number; name: string; phone: string | null; email: string | null; pets: { id: number; name: string; breed: string | null; size: string; long_hair: boolean }[] };
const found = ref<Found[]>([]);
const search = ref('');
let searchTimer: number | undefined;

watch(search, (q) => {
    window.clearTimeout(searchTimer);
    found.value = [];

    if (q.trim().length >= 2) {
        searchTimer = window.setTimeout(async () => {
            found.value = await getJson<Found[]>(`/admin/reservations/customers?q=${encodeURIComponent(q.trim())}`).catch(() => []);
        }, 300);
    }
});

const useCustomer = (c: Found) => {
    Object.assign(contact, { name: c.name, phone: c.phone ?? '', email: c.email ?? '' });

    if (c.pets.length && !pets.some((p) => p.name.trim())) {
        const items = pets[0].items;
        pets.splice(0, pets.length, ...c.pets.slice(0, 8).map((p) => ({ ...newPet(), name: p.name, breed: p.breed ?? '', size: p.size, long_hair: p.long_hair })));
        pets[0].items = items;
    }

    search.value = '';
};

const pickService = (item: BookingItem) => {
    // Los paquetes piden un número exacto de días: al cambiar se empieza de nuevo.
    if (item.category === 'daycare') {
        item.slots = [];
    }
};

const range = (item: BookingItem) => {
    if (!item.starts_on || !item.ends_on) {
        return '';
    }

    const nights = Math.round((new Date(`${item.ends_on}T12:00:00`).getTime() - new Date(`${item.starts_on}T12:00:00`).getTime()) / 864e5);

    return `Del ${date(item.starts_on)} al ${date(item.ends_on)} · ${nights} noche${nights === 1 ? '' : 's'}`;
};
</script>

<template>
    <form class="b-layout" @submit.prevent="submit">
        <div class="b-form">
            <section v-if="admin" class="b-block">
                <header><h2>Cliente registrado</h2></header>
                <label class="k-field">
                    <span>Buscar por nombre o teléfono</span>
                    <input v-model="search" type="search" class="k-input" autocomplete="off" />
                </label>
                <div v-if="found.length" class="k-chips">
                    <button v-for="c in found" :key="c.id" type="button" class="k-chip" @click="useCustomer(c)">
                        {{ c.name }} · {{ c.phone }}<template v-if="c.pets.length"> ({{ c.pets.map((p) => p.name).join(', ') }})</template>
                    </button>
                </div>
            </section>

            <section v-for="(pet, i) in pets" :key="pet.key" class="b-block">
                <header>
                    <h2>{{ pet.name.trim() || (pets.length > 1 ? `Mascota ${i + 1}` : 'Tu mascota') }}</h2>
                    <button v-if="pets.length > 1" type="button" class="b-remove" @click="pets.splice(i, 1)">Quitar</button>
                </header>

                <div class="k-fields">
                    <label class="k-field"><span>Nombre</span><input v-model="pet.name" class="k-input" maxlength="80" required /></label>
                    <label class="k-field"><span>Raza (opcional)</span><input v-model="pet.breed" class="k-input" maxlength="80" /></label>
                </div>

                <div class="k-field">
                    <span>Tamaño</span>
                    <div class="k-chips">
                        <button v-for="(label, key) in booking.sizes" :key="key" type="button" class="k-chip" :class="{ on: pet.size === key }" :aria-pressed="pet.size === key" @click="pet.size = String(key)">{{ label }}</button>
                    </div>
                </div>

                <label class="k-row"><input v-model="pet.long_hair" type="checkbox" class="size-5 accent-[#4e3c57]" /> Tiene pelo largo</label>

                <div v-for="(item, j) in pet.items" :key="item.key" class="b-service">
                    <div class="k-between">
                        <strong>{{ booking.categories[item.category] }}</strong>
                        <button type="button" class="b-remove" @click="pet.items.splice(j, 1)">Quitar servicio</button>
                    </div>

                    <label v-if="servicesOf(item.category).length > 1" class="k-field">
                        <span>Servicio</span>
                        <select v-model="item.service_id" class="k-input" @change="pickService(item)">
                            <option :value="null" disabled>Elige un servicio</option>
                            <option v-for="s in servicesOf(item.category)" :key="s.id" :value="s.id" :disabled="!!pet.size && priceOf(s.id, pet) === undefined">
                                {{ s.name }}{{ pet.size && priceOf(s.id, pet) !== undefined ? ` · ${money(priceOf(s.id, pet))}` : '' }}
                            </option>
                        </select>
                    </label>

                    <p v-if="service(item)" class="k-muted">
                        {{ service(item)?.description }}
                        <b v-if="item.category === 'hotel' && pet.size">{{ money(priceOf(item.service_id, pet)) }} por noche.</b>
                    </p>

                    <div v-if="service(item)" class="b-slot">
                        <span class="k-label">
                            {{ item.category === 'hotel' ? 'Toca el día de entrada y luego el de salida' : item.category === 'grooming' ? 'Elige el día y la hora' : service(item)!.sessions > 1 ? `Elige ${service(item)!.sessions} días de la misma semana` : 'Elige uno o varios días' }}
                        </span>
                        <BookingCalendar
                            v-model:start="item.starts_on"
                            v-model:end="item.ends_on"
                            v-model:slots="item.slots"
                            :category="item.category"
                            :max-date="booking.maxDate"
                            :limit="service(item)!.sessions > 1 ? service(item)!.sessions : undefined"
                        />
                    </div>

                    <template v-if="item.category === 'hotel' && item.starts_on">
                        <p v-if="range(item)"><b>{{ range(item) }}</b></p>
                        <label class="k-field" style="max-width: 220px">
                            <span>Hora de llegada</span>
                            <select v-model="item.arrival_time" class="k-input">
                                <option v-for="t in arrivals" :key="t" :value="t">{{ t }}</option>
                            </select>
                            <small>Salida: antes de las {{ booking.checkout }}.</small>
                        </label>
                    </template>

                    <ul v-if="item.slots.length" class="k-chips">
                        <li v-for="slot in item.slots" :key="slot.date" class="k-chip" style="display: flex; gap: 8px; align-items: center">
                            {{ date(slot.date, { weekday: 'short', day: 'numeric', month: 'short' }) }}<template v-if="slot.time">, {{ slot.time }}</template>
                            <button type="button" :aria-label="`Quitar ${slot.date}`" @click="item.slots = item.slots.filter((s) => s.date !== slot.date)">✕</button>
                        </li>
                    </ul>
                    <p v-if="item.category === 'grooming' && item.slots.length" class="k-muted">¿Quieres más citas este mes? Toca otro día del calendario.</p>
                </div>

                <div class="k-field">
                    <span>{{ pet.items.length ? 'Agregar otro servicio' : '¿Qué servicio necesita?' }}</span>
                    <div class="k-chips">
                        <button v-for="c in areas" :key="c" type="button" class="k-chip" @click="pet.items.push(newItem(c))">+ {{ booking.categories[c] }}</button>
                    </div>
                </div>

                <label class="k-field">
                    <span>Cuidados especiales (opcional)</span>
                    <textarea v-model="pet.notes" class="k-input" maxlength="1000" placeholder="Alergias, medicinas, carácter…" />
                </label>
            </section>

            <button v-if="pets.length < 8" type="button" class="k-chip" style="justify-self: start" @click="pets.push(newPet())">+ Agregar otra mascota</button>

            <section v-if="booking.products.length" class="b-block">
                <header><h2>¿Agregamos algo más? (opcional)</h2></header>
                <div class="b-products">
                    <div v-for="p in booking.products" :key="p.id" class="b-product">
                        <span><b>{{ p.name }}</b>{{ money(p.price) }}</span>
                        <span class="k-qty">
                            <button type="button" :aria-label="`Quitar ${p.name}`" :disabled="!products[p.id]" @click="products[p.id]--"><Minus :size="14" style="margin: auto" /></button>
                            <b style="display: inline">{{ products[p.id] ?? 0 }}</b>
                            <button type="button" :aria-label="`Agregar ${p.name}`" @click="products[p.id] = (products[p.id] ?? 0) + 1"><Plus :size="14" style="margin: auto" /></button>
                        </span>
                    </div>
                </div>
            </section>

            <section class="b-block">
                <header><h2>{{ admin ? 'Datos del cliente' : 'Tus datos' }}</h2></header>
                <div class="k-fields">
                    <label class="k-field wide"><span>Nombre completo</span><input v-model="contact.name" class="k-input" autocomplete="name" maxlength="120" required /></label>
                    <label class="k-field"><span>Teléfono</span><input v-model="contact.phone" type="tel" class="k-input" autocomplete="tel" maxlength="30" required /><small>A 10 dígitos.</small></label>
                    <label class="k-field"><span>Correo{{ admin ? ' (opcional)' : '' }}</span><input v-model="contact.email" type="email" class="k-input" autocomplete="email" :required="!admin" /><small>Ahí enviamos la confirmación.</small></label>
                    <label class="k-field wide"><span>Comentarios (opcional)</span><textarea v-model="notes" class="k-input" maxlength="1000" /></label>
                </div>
            </section>
        </div>

        <aside class="b-summary" aria-live="polite">
            <h2>Resumen</h2>

            <template v-if="quote">
                <ul>
                    <li v-for="(l, i) in quote.lines" :key="i">
                        <span>
                            {{ l.quantity > 1 || !l.service_id ? `${l.quantity} × ` : '' }}{{ l.description }}
                            <small v-if="l.pet_name">{{ l.pet_name }}</small>
                            <small v-if="l.discount > 0">{{ l.offer_name }}: −{{ money(l.discount) }}</small>
                        </span>
                        <span>{{ money(l.total) }}</span>
                    </li>
                </ul>
                <hr />
                <div v-if="quote.discount > 0" class="b-sum"><span>Ahorras con ofertas</span><span>{{ money(quote.discount) }}</span></div>
                <div v-if="quote.coupon" class="b-sum">
                    <span>Cupón {{ quote.coupon }} <button type="button" style="text-decoration: underline" @click="removeCoupon">quitar</button></span>
                    <span>−{{ money(quote.coupon_discount) }}</span>
                </div>
                <div class="b-sum b-total"><span>Total</span><span>{{ money(quote.total) }}</span></div>

                <div v-if="!quote.coupon" class="k-row" style="flex-wrap: nowrap">
                    <input v-model="coupon" class="k-input" placeholder="Cupón" aria-label="Código de cupón" maxlength="40" @keydown.enter.prevent="applyCoupon" />
                    <button type="button" class="k-chip" :disabled="!coupon.trim()" @click="applyCoupon">Aplicar</button>
                </div>
                <p v-if="couponError" class="b-alert">{{ couponError }}</p>
            </template>
            <p v-else-if="quoteError" class="b-alert">{{ quoteError }}</p>
            <p v-else>{{ missing || 'Calculando el total…' }}</p>

            <p v-if="submitError" class="b-alert" role="alert">{{ submitError }}</p>
            <slot name="payment" />
            <button type="submit" class="b-go" :disabled="!quote || quoting || sending || blocked">{{ sending ? 'Un momento…' : submitLabel }}</button>
            <small v-if="notice">{{ notice }}</small>
        </aside>
    </form>
</template>
