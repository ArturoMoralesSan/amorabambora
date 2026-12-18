<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import { confirmAction } from '@/lib/confirm';
import { image } from '@/lib/format';

const props = defineProps<{ about: any }>();

const form = useForm({
    title: props.about.title ?? '',
    text: props.about.text ?? '',
    mission: props.about.mission ?? '',
    vision: props.about.vision ?? '',
    objectives: props.about.objectives ?? '',
    images: [] as File[],
});
const input = ref<HTMLInputElement | null>(null);

const submit = () =>
    form.post('/admin/about', {
        preserveScroll: true,
        onSuccess: () => {
            form.images = [];

            if (input.value) {
                input.value.value = '';
            }
        },
    });

const remove = async (id: number) => {
    if (await confirmAction('¿Quitar esta foto?', 'Se borrará de la galería del sitio.', 'Quitar')) {
        router.delete(`/admin/about/images/${id}`, { preserveScroll: true, preserveState: true });
    }
};
</script>

<template>
    <Head title="Acerca de" />
    <div class="admin-page">
        <PageHeader title="Acerca de" subtitle="Lo que se muestra en la página Acerca de del sitio." />
        <form class="k-card k-stack" style="max-width: 860px" @submit.prevent="submit">
            <label class="k-field"><span>Título</span><input v-model="form.title" class="k-input" maxlength="160" /></label>
            <label class="k-field"><span>Presentación</span><textarea v-model="form.text" class="k-input" style="min-height: 140px" /></label>
            <label class="k-field"><span>Misión</span><textarea v-model="form.mission" class="k-input" /></label>
            <label class="k-field"><span>Visión</span><textarea v-model="form.vision" class="k-input" /></label>
            <label class="k-field"><span>Objetivos</span><textarea v-model="form.objectives" class="k-input" /></label>

            <div v-if="about.images.length" class="k-row">
                <figure v-for="i in about.images" :key="i.id" class="k-field" style="width: 150px">
                    <img loading="lazy" decoding="async" :src="image(i.image)" alt="" style="height: 110px; width: 150px; border-radius: 10px; object-fit: cover" />
                    <button type="button" class="action-btn" @click="remove(i.id)">Quitar</button>
                </figure>
            </div>
            <label class="k-field">
                <span>Agregar fotos a la galería</span>
                <input ref="input" type="file" multiple accept="image/jpeg,image/png,image/webp" class="k-input" @change="form.images = Array.from(($event.target as HTMLInputElement).files ?? [])" />
            </label>
            <p v-for="e in form.errors" :key="e" class="k-error">{{ e }}</p>
            <div><button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">{{ form.processing ? 'Guardando…' : 'Guardar' }}</button></div>
        </form>
    </div>
</template>
