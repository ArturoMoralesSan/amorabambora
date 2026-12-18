<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import Hero from '@/components/site/Hero.vue';
import type { Banner } from '@/components/site/Hero.vue';
import { image } from '@/lib/format';

defineProps<{
    banners: Banner[];
    about: {
        title: string | null;
        text: string | null;
        mission: string | null;
        vision: string | null;
        objectives: string | null;
        images: { id: number; image: string }[];
    } | null;
}>();
</script>

<template>
    <Head title="Acerca de" />
    <Hero :banners="banners" />
    <section class="s-section">
        <div class="s-wrap s-about">
            <div style="display: grid; gap: 18px">
                <h1>{{ about?.title || 'Acerca de AmoraBambora' }}</h1>
                <p class="s-prose" style="font-size: 18px">{{ about?.text }}</p>
            </div>
            <img loading="lazy" decoding="async" src="/images/logo.png" alt="" style="max-height: 420px; margin: auto" />
        </div>
    </section>

    <section v-if="about?.mission || about?.vision || about?.objectives" class="s-values">
        <div class="s-wrap s-areas">
            <div v-if="about.mission" class="s-area"><h2>Misión</h2><p class="s-prose">{{ about.mission }}</p></div>
            <div v-if="about.vision" class="s-area"><h2>Visión</h2><p class="s-prose">{{ about.vision }}</p></div>
            <div v-if="about.objectives" class="s-area"><h2>Objetivos</h2><p class="s-prose">{{ about.objectives }}</p></div>
        </div>
    </section>

    <section v-if="about?.images.length" class="s-section">
        <div class="s-wrap">
            <h2 style="margin-bottom: 22px">Galería</h2>
            <div class="s-gallery"><img v-for="i in about.images" :key="i.id" loading="lazy" decoding="async" :src="image(i.image)" alt="" /></div>
        </div>
    </section>
</template>
