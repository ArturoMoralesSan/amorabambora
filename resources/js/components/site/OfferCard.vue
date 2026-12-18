<script setup lang="ts">
import { date, image, money } from '@/lib/format';

export type SiteOffer = { id: number; name: string; description: string | null; image: string | null; type: string; value: number; ends_on: string | null };

defineProps<{ offer: SiteOffer }>();
</script>

<template>
    <article class="s-offer">
        <img v-if="offer.image" loading="lazy" decoding="async" :src="image(offer.image)" alt="" />
        <strong>{{ offer.type === 'percent' ? `${offer.value} %` : money(offer.value) }}</strong>
        <h3>{{ offer.name }}</h3>
        <p v-if="offer.description">{{ offer.description }}</p>
        <small v-if="offer.ends_on">Hasta el {{ date(offer.ends_on) }}</small>
    </article>
</template>
