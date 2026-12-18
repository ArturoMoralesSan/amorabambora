<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';

import { image } from '@/lib/format';
import { shrink } from '@/lib/shrink';

type Photo = { id: number; image: string };

const props = defineProps<{ id: string; photos: Photo[]; max: number }>();
const files = defineModel<File[]>({ required: true });
const removed = defineModel<number[]>('removed', { required: true });
const busy = defineModel<boolean>('busy', { default: false });

const previews = ref<string[]>([]);
onBeforeUnmount(() => previews.value.forEach((url) => URL.revokeObjectURL(url)));

const kept = computed(() => props.photos.filter((p) => !removed.value.includes(p.id)));
const free = computed(() => Math.max(0, props.max - kept.value.length - files.value.length));
const skipped = ref(0);

const add = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const chosen = Array.from(input.files ?? []);
    const accepted = chosen.slice(0, free.value);
    input.value = '';
    skipped.value = chosen.length - accepted.length;
    busy.value = true;

    for (const file of accepted) {
        const small = await shrink(file);
        files.value = [...files.value, small];
        previews.value.push(URL.createObjectURL(small));
    }

    busy.value = false;
};

const drop = (index: number) => {
    files.value = files.value.filter((_, i) => i !== index);
    URL.revokeObjectURL(previews.value.splice(index, 1)[0]);
    skipped.value = 0;
};

const remove = (id: number) => {
    removed.value = [...removed.value, id];
    skipped.value = 0;
};
</script>

<template>
    <div v-if="kept.length || previews.length" class="k-row" style="align-items: flex-start">
        <figure v-for="p in kept" :key="p.id" class="k-field" style="width: 130px">
            <img loading="lazy" decoding="async" :src="image(p.image)" alt="" class="k-photo" />
            <button type="button" class="action-btn" @click="remove(p.id)">Quitar</button>
        </figure>
        <figure v-for="(url, i) in previews" :key="url" class="k-field" style="width: 130px">
            <img :src="url" alt="" class="k-photo" />
            <button type="button" class="action-btn" :disabled="busy" @click="drop(i)">Quitar</button>
        </figure>
    </div>
    <input :id="id" type="file" multiple accept="image/jpeg,image/png,image/webp" class="k-input" :disabled="busy || !free" @change="add" />
    <small>{{ busy ? 'Preparando las fotos…' : `${kept.length + files.length} de ${max} fotos. Puedes elegir varias a la vez; los cambios se aplican al guardar.` }}</small>
    <p v-if="skipped" class="k-error">No se agregaron {{ skipped }} porque la galería admite hasta {{ max }} fotos.</p>
</template>
