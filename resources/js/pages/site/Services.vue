<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

import Closing from '@/components/site/Closing.vue';
import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import PawTrail from '@/components/site/PawTrail.vue';
import Photos from '@/components/site/Photos.vue';
import ServiceIcon from '@/components/site/ServiceIcon.vue';
import Training from '@/components/site/Training.vue';
import { money } from '@/lib/format';

type Price = { size: string; long_hair: boolean; price: number };
type Service = {
    id: number;
    name: string;
    description: string | null;
    prices: Price[];
    photos: string[];
};

const props = defineProps<{
    banners: Banner[];
    services: Record<string, Service[]>;
    categories: Record<string, string>;
    sizes: Record<string, string>;
}>();

const price = (s: Service, size: string, long: boolean) =>
    s.prices.find((p) => p.size === size && p.long_hair === long)?.price;

/** Si todos los tamaños cuestan lo mismo basta con un precio. */
const flat = (s: Service) =>
    s.prices.length && s.prices.every((p) => p.price === s.prices[0].price)
        ? s.prices[0].price
        : null;

const isFlat = (category: string) =>
    props.services[category].every((s) => flat(s) !== null);

const intro: Record<string, string> = {
    hotel: 'Suites cómodas y seguras. Precio por noche.',
    grooming:
        'Precio por cita. “P. largo” es el precio para mascotas de pelo largo.',
    daycare: 'Mismo precio para todos los tamaños.',
};
</script>

<template>
    <Head title="Servicios y precios" />
    <Hero :banners="banners" />
    <section class="s-section">
        <PawTrail />
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h1>Servicios y precios</h1>
                    <p>
                        El precio depende del tamaño de tu mascota. Si dudas
                        cuál le toca, elige el más parecido y lo confirmamos al
                        recibirla.
                    </p>
                </div>
                <Link href="/reservar" class="s-btn">Reservar</Link>
            </div>
        </div>
    </section>

    <template v-for="(label, category) in categories" :key="category">
        <section
            v-if="services[category]?.length"
            class="s-block"
        >
            <PawTrail />
            <div class="s-wrap">
                <div class="s-head" style="margin-bottom: 16px">
                    <div>
                        <h2>{{ label }}</h2>
                        <p>{{ intro[category] }}</p>
                    </div>
                    <Link :href="`/reservar?area=${category}`" class="s-link"
                        >Reservar {{ label.toLowerCase() }}</Link
                    >
                </div>

                <div v-if="isFlat(String(category))" class="s-grid">
                    <article
                        v-for="s in services[category]"
                        :key="s.id"
                        class="s-card"
                    >
                        <Photos :photos="s.photos" :name="s.name"><ServiceIcon :category="String(category)" /></Photos>
                        <h3>{{ s.name }}</h3>
                        <p>{{ s.description }}</p>
                        <span class="s-price">{{ money(flat(s)) }}</span>
                    </article>
                </div>

                <div v-else class="s-prices">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Servicio</th>
                                <th
                                    v-for="(size, key) in sizes"
                                    :key="key"
                                    scope="col"
                                >
                                    {{ size }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in services[category]" :key="s.id">
                                <td>
                                    <div class="s-service">
                                        <Photos :photos="s.photos" :name="s.name"><ServiceIcon :category="String(category)" /></Photos>
                                        <div>
                                            <b>{{ s.name }}</b>
                                            <small>{{ s.description }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td v-for="(size, key) in sizes" :key="key">
                                    {{
                                        price(s, String(key), false) ===
                                        undefined
                                            ? '—'
                                            : money(
                                                  price(s, String(key), false),
                                              )
                                    }}
                                    <small
                                        v-if="
                                            price(s, String(key), true) !==
                                                undefined &&
                                            price(s, String(key), true) !==
                                                price(s, String(key), false)
                                        "
                                    >
                                        P. largo
                                        {{ money(price(s, String(key), true)) }}
                                    </small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </template>

    <section class="s-block">
        <PawTrail />
        <div class="s-wrap">
            <h2 style="margin-bottom: 18px">Entrenamiento</h2>
            <div class="s-single"><Training /></div>
        </div>
    </section>
    <Closing title="Te esperamos" text="Elige el servicio y la fecha; nosotros preparamos todo para recibir a tu mascota." href="/ofertas" label="Ver ofertas" />
</template>
