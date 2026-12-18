<script setup lang="ts">
import Photos from '@/components/site/Photos.vue';
import { image, money } from '@/lib/format';

export type SiteProduct = { id: number; category: string; name: string; description: string | null; image: string | null; price: number; available: boolean; photos: string[] };

defineProps<{ product: SiteProduct }>();
</script>

<template>
    <article class="s-product">
        <Photos :photos="product.photos" :name="product.name"><img loading="lazy" decoding="async" :src="image(product.image, 'images/productos.png')" alt="" /></Photos>
        <div>
            <h3>{{ product.name }}</h3>
            <p v-if="product.description">{{ product.description }}</p>
            <span>{{ money(product.price) }}</span>
            <small v-if="!product.available">Agotado por ahora</small>
        </div>
    </article>
</template>
