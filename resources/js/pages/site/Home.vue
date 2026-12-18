<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Bath, HandHeart, HouseHeart } from 'lucide-vue-next';
import { computed } from 'vue';

import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import OfferCard from '@/components/site/OfferCard.vue';
import type { SiteOffer } from '@/components/site/OfferCard.vue';
import ProductCard from '@/components/site/ProductCard.vue';
import type { SiteProduct } from '@/components/site/ProductCard.vue';
import ServiceIcon from '@/components/site/ServiceIcon.vue';
import Training from '@/components/site/Training.vue';
import { image, money } from '@/lib/format';

const props = defineProps<{
    banners: Banner[];
    areas: { category: string; name: string; from: number | null; photo: string | null }[];
    offers: SiteOffer[];
    products: SiteProduct[];
    about: { title: string | null; text: string | null; images: { id: number; image: string }[] } | null;
}>();

const heroes = computed<Banner[]>(() =>
    props.banners.length
        ? props.banners
        : [
              {
                  id: 0,
                  title: 'Su segundo hogar, con todo el cariño',
                  description: 'Hotel, estética y guardería para tu mascota.',
                  image: null,
                  button_text: 'Reservar ahora',
                  button_url: '/reservar',
              },
          ],
);

const names: Record<string, string> = { hotel: 'Hotel premium', grooming: 'Estética y spa canino' };

const copy: Record<string, string> = {
    hotel: 'Suites cómodas y seguras para que descanse mientras viajas. Se cobra por noche, según su tamaño.',
    grooming: 'Baño, corte, deslanado, uñas y dientes, con cita a la hora que elijas.',
    daycare: 'Medio día, media tarde o el día completo, por visita o en paquete semanal.',
};
</script>

<template>
    <Head title="Hotel, estética y guardería para mascotas" />

    <Hero :banners="heroes" heading="h1" />

    <section v-if="about?.text" class="s-band berry s-paws">
        <div class="s-wrap s-message">
            <h2>{{ about.title }}</h2>
            <p class="s-prose">{{ about.text }}</p>
        </div>
    </section>

    <section class="s-band teal" aria-label="Cómo cuidamos a tu mascota">
        <div class="s-wrap s-trust">
            <div>
                <HandHeart :size="30" :stroke-width="1.6" />
                <h3>En buenas manos</h3>
                <p>Cuidamos a tu mascota como si fuera nuestra, atentos a ella en todo momento para que tú estés tranquilo.</p>
            </div>
            <div>
                <Bath :size="30" :stroke-width="1.6" />
                <h3>Un baño con paciencia</h3>
                <p>La tratamos con suavidad y a su ritmo, para que bañarse sea un rato agradable y no un susto.</p>
            </div>
            <div>
                <HouseHeart :size="30" :stroke-width="1.6" />
                <h3>Como en casa</h3>
                <p>Un lugar cómodo, con juegos, descanso y mucho cariño, donde se sentirá a gusto desde que llega.</p>
            </div>
        </div>
    </section>

    <section class="s-section">
        <div class="s-wrap">
            <div class="s-head"><h2>Servicios</h2></div>
            <div class="s-areas four">
                <Link v-for="a in areas" :key="a.category" :href="`/reservar?area=${a.category}`" class="s-area" :class="a.category">
                    <img v-if="a.photo" loading="lazy" decoding="async" :src="image(a.photo)" alt="" class="s-area-photo" />
                    <ServiceIcon v-else :category="a.category" />
                    <h3>{{ names[a.category] ?? a.name }}</h3>
                    <p>{{ copy[a.category] }}</p>
                    <b v-if="a.from !== null">Desde {{ money(a.from) }}</b>
                </Link>
                <Training />
            </div>
        </div>
    </section>

    <section v-if="offers.length" class="s-band violet">
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h2>Ofertas</h2>
                    <p>Se aplican solas al reservar.</p>
                </div>
                <Link href="/ofertas" class="s-link">Ver todas</Link>
            </div>
            <div class="s-grid"><OfferCard v-for="o in offers" :key="o.id" :offer="o" /></div>
        </div>
    </section>

    <section v-if="products.length" class="s-band">
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h2>Cafetería, premios y alimento</h2>
                    <p>Algo para ti y algo para tu mascota. Agrégalo al reservar o cómpralo en el mostrador.</p>
                </div>
                <Link href="/productos" class="s-link">Ver productos</Link>
            </div>
            <div class="s-products"><ProductCard v-for="p in products" :key="p.id" :product="p" /></div>
        </div>
    </section>
</template>
