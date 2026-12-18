<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

import Closing from '@/components/site/Closing.vue';
import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import OfferCard from '@/components/site/OfferCard.vue';
import type { SiteOffer } from '@/components/site/OfferCard.vue';
import PawTrail from '@/components/site/PawTrail.vue';

defineProps<{ banners: Banner[]; offers: Record<string, SiteOffer[]> }>();
</script>

<template>
    <Head title="Ofertas" />
    <Hero :banners="banners" />
    <section class="s-section">
        <PawTrail />
        <div class="s-wrap">
            <div class="s-head">
                <div>
                    <h1>Ofertas</h1>
                    <p>El descuento se aplica solo al reservar. Si tu reservación cumple con varias, usamos la que más te conviene.</p>
                </div>
                <Link href="/reservar" class="s-btn">Reservar</Link>
            </div>
            <p v-if="!Object.keys(offers).length">Por ahora no hay ofertas. Consulta nuestros <Link href="/servicios" class="s-link">precios</Link>.</p>
        </div>
    </section>
    <section v-for="(list, group) in offers" :key="group" class="s-block">
        <PawTrail />
        <div class="s-wrap">
            <h2 style="margin-bottom: 18px">{{ group }}</h2>
            <div class="s-grid"><OfferCard v-for="o in list" :key="o.id" :offer="o" /></div>
        </div>
    </section>
    <Closing title="¿Ya elegiste la tuya?" text="Escoge tus fechas y el descuento aparece solo en el total." href="/productos" label="Ver productos" />
</template>
