<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { image } from '@/lib/format';

export type Banner = { id: number; title: string; description: string | null; image: string | null; button_text: string | null; button_url: string | null };

/** En el inicio el título es el h1; en las demás páginas el h1 sigue siendo el de la página. */
const props = withDefaults(defineProps<{ banners: Banner[]; heading?: 'h1' | 'h2' }>(), { heading: 'h2' });

const index = ref(0);
const banner = computed(() => props.banners[index.value] ?? props.banners[0]);

let timer: number | undefined;
const stop = () => window.clearInterval(timer);

/** Cambia solo cada 6 segundos; se pausa con el mouse encima o al navegar con teclado, y luego sigue. */
const play = () => {
    stop();

    if (props.banners.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        timer = window.setInterval(() => (index.value = (index.value + 1) % props.banners.length), 6000);
    }
};

onMounted(play);

/** Se adelanta solo la foto que sigue, para que el cambio no parpadee. */
watch(
    index,
    (i) => {
        const next = props.banners[(i + 1) % props.banners.length]?.image;

        if (next && props.banners.length > 1) {
            new Image().src = image(next);
        }
    },
    { immediate: true },
);
onBeforeUnmount(stop);

let hovering = false;
const hover = (event: PointerEvent, inside: boolean) => {
    if (event.pointerType === 'mouse') {
        hovering = inside;

        if (inside) {
            stop();
        } else {
            play();
        }
    }
};

const focus = (event: FocusEvent) => {
    if ((event.target as HTMLElement).matches(':focus-visible')) {
        stop();
    }
};

const blur = () => {
    if (!hovering) {
        play();
    }
};

/** Al elegir uno a mano se reinicia la cuenta. */
const pick = (i: number) => {
    index.value = i;

    if (!hovering) {
        play();
    }
};

const move = (step: number) => pick((index.value + step + props.banners.length) % props.banners.length);

/** En el celular también se cambia deslizando el dedo. */
const start = { x: 0, y: 0 };
const touch = (event: TouchEvent) => {
    start.x = event.touches[0].clientX;
    start.y = event.touches[0].clientY;
};

const swipe = (event: TouchEvent) => {
    const end = event.changedTouches[0];
    const x = end.clientX - start.x;
    const y = end.clientY - start.y;

    if (props.banners.length > 1 && Math.abs(x) > 50 && Math.abs(x) > Math.abs(y) * 1.5) {
        move(x < 0 ? 1 : -1);
    }
};
</script>

<template>
    <section v-if="banner" class="s-hero" :class="{ inner: heading === 'h2' }" @pointerenter="hover($event, true)" @pointerleave="hover($event, false)" @focusin="focus" @focusout="blur" @touchstart.passive="touch" @touchend.passive="swipe">
        <Transition name="s-fade">
            <img v-if="banner.image" :key="banner.id" fetchpriority="high" :src="image(banner.image)" alt="" class="s-hero-photo" />
        </Transition>
        <div class="s-wrap">
            <div class="s-hero-text">
                <component :is="heading" :key="`t${banner.id}`" class="s-enter">{{ banner.title }}</component>
                <p v-if="banner.description" :key="`p${banner.id}`" class="s-enter">{{ banner.description }}</p>
                <a v-if="banner.button_text && banner.button_url" :key="`b${banner.id}`" :href="banner.button_url" class="s-btn s-enter">{{ banner.button_text }}</a>
                <div v-if="banners.length > 1" class="s-hero-nav">
                    <button type="button" class="s-arrow" aria-label="Banner anterior" @click="move(-1)"><ChevronLeft :size="26" /></button>
                    <div class="s-dots">
                        <button v-for="(b, i) in banners" :key="b.id" type="button" :class="{ on: i === index }" :aria-label="`Ver banner ${i + 1}`" @click="pick(i)"><i /></button>
                    </div>
                    <button type="button" class="s-arrow" aria-label="Banner siguiente" @click="move(1)"><ChevronRight :size="26" /></button>
                </div>
            </div>
            <img v-if="!banner.image" src="/images/logo.png" alt="Mascota de AmoraBambora: un xoloitzcuintle de colores" class="s-hero-pet s-enter" />
        </div>
    </section>
</template>
