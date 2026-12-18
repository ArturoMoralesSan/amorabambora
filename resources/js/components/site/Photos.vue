<script setup lang="ts">
import { ChevronLeft, ChevronRight, Images, X } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

import { image } from '@/lib/format';

/** Foto que abre la galería. Sin fotos se muestra el contenido del slot (el icono de siempre). */
const props = defineProps<{ photos: string[]; name: string }>();

const dialog = ref<HTMLDialogElement | null>(null);
const open = ref(false);
const index = ref(0);

const show = async () => {
    index.value = 0;
    open.value = true;
    await nextTick();
    dialog.value?.showModal();
};

const move = (step: number) => (index.value = (index.value + step + props.photos.length) % props.photos.length);
</script>

<template>
    <button v-if="photos.length" type="button" class="s-photo" :aria-label="`Ver fotos de ${name}`" @click="show">
        <img loading="lazy" decoding="async" :src="image(photos[0])" alt="" />
        <i v-if="photos.length > 1"><Images :size="13" />{{ photos.length }}</i>
    </button>
    <slot v-else />

    <Teleport v-if="open" to=".site">
        <dialog
            ref="dialog"
            class="s-viewer"
            :aria-label="`Fotos de ${name}`"
            @close="open = false"
            @click.self="dialog?.close()"
            @keydown.left.prevent="move(-1)"
            @keydown.right.prevent="move(1)"
        >
            <header>
                <h3>{{ name }}</h3>
                <button type="button" aria-label="Cerrar" @click="dialog?.close()"><X :size="24" /></button>
            </header>
            <div class="s-viewer-main">
                <button v-if="photos.length > 1" type="button" aria-label="Foto anterior" @click="move(-1)"><ChevronLeft :size="28" /></button>
                <img :src="image(photos[index])" :alt="`${name}, foto ${index + 1} de ${photos.length}`" />
                <button v-if="photos.length > 1" type="button" aria-label="Foto siguiente" @click="move(1)"><ChevronRight :size="28" /></button>
            </div>
            <div v-if="photos.length > 1" class="s-viewer-thumbs">
                <button v-for="(p, i) in photos" :key="p" type="button" :class="{ on: i === index }" :aria-label="`Ver foto ${i + 1}`" :aria-current="i === index" @click="index = i">
                    <img loading="lazy" decoding="async" :src="image(p)" alt="" />
                </button>
            </div>
        </dialog>
    </Teleport>
</template>
