<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

import Closing from '@/components/site/Closing.vue';
import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import PawTrail from '@/components/site/PawTrail.vue';
import ProductCard from '@/components/site/ProductCard.vue';
import type { SiteProduct } from '@/components/site/ProductCard.vue';

defineProps<{ banners: Banner[]; products: Record<string, SiteProduct[]> }>();
</script>

<template>
    <Head title="Productos" />
    <Hero :banners="banners" />
    <section class="s-section">
        <PawTrail />
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h1>Productos</h1>
                    <p>Café para ti; premios, galletas y alimento para tu mascota. Agrégalos al reservar y te los entregamos ese día.</p>
                </div>
                <Link href="/reservar" class="s-btn">Reservar</Link>
            </div>
            <p v-if="!Object.keys(products).length">Pronto habrá productos aquí.</p>
        </div>
    </section>
    <section v-for="(list, category) in products" :key="category" class="s-block">
        <PawTrail />
        <div class="s-wrap">
            <h2 style="margin-bottom: 18px">{{ category }}</h2>
            <div class="s-products"><ProductCard v-for="p in list" :key="p.id" :product="p" /></div>
        </div>
    </section>
    <Closing title="Llévatelo en tu próxima visita" text="Elige tus productos al reservar y los tendremos listos cuando llegues." href="/servicios" label="Ver servicios y precios" />
</template>
