<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

import GalleryField from '@/components/admin/GalleryField.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { image } from '@/lib/format';
import { shrink } from '@/lib/shrink';

type Field = {
    key: string;
    label: string;
    type: 'text' | 'textarea' | 'number' | 'money' | 'select' | 'switch' | 'date' | 'image' | 'gallery' | 'prices';
    required?: boolean;
    half?: boolean;
    max?: number;
    help?: string;
    default?: any;
    options?: Record<string, string>;
    sizes?: Record<string, string>;
    suggestions?: string[];
    showIf?: Record<string, string[]>;
};

const props = defineProps<{ meta: { module: string; title: string; createLabel: string }; fields: Field[]; record: Record<string, any> | null }>();

const url = `/admin/${props.meta.module}`;

const initial: Record<string, any> = {};

for (const f of props.fields) {
    // Solo viajan las fotos nuevas y las que se quitan.
    if (f.type === 'gallery') {
        initial[f.key] = [];
        initial[`${f.key}_remove`] = [];
        continue;
    }

    // El archivo se manda solo si se elige uno nuevo.
    const value = f.type === 'image' ? null : (props.record?.[f.key] ?? f.default ?? null);
    // Copia simple: structuredClone falla con los objetos reactivos de Vue (la tabla de precios).
    initial[f.key] = value !== null && typeof value === 'object' ? { ...value } : value;
}

const form = useForm(initial);
const visible = computed(() => props.fields.filter((f) => !f.showIf || Object.entries(f.showIf).every(([key, values]) => values.includes(form[key]))));

const preview = ref<string | null>(null);
const release = () => preview.value && URL.revokeObjectURL(preview.value);
onBeforeUnmount(release);

/** Mientras se preparan las fotos no se puede guardar. */
const busy = ref(false);

const choose = async (key: string, event: Event) => {
    const chosen = (event.target as HTMLInputElement).files?.[0];
    busy.value = true;
    const file = chosen ? await shrink(chosen) : null;
    busy.value = false;
    form[key] = file;
    release();
    preview.value = file ? URL.createObjectURL(file) : null;
};

const submit = () => {
    const done = { preserveScroll: true };
    form.transform((data) => ({ ...data, ...(props.record ? { _method: 'put' } : {}) })).post(props.record ? `${url}/${props.record.id}` : url, done);
};

const errorOf = (key: string) => form.errors[key] ?? Object.entries(form.errors).find(([k]) => k.startsWith(`${key}.`))?.[1];
</script>

<template>
    <Head :title="record ? `Editar · ${meta.title}` : meta.createLabel" />
    <div class="admin-page">
        <PageHeader :eyebrow="meta.title" :title="record ? String(record.name ?? record.title ?? record.code) : meta.createLabel" />

        <form class="k-card k-stack" @submit.prevent="submit">
            <div class="k-fields">
                <div v-for="f in visible" :key="f.key" class="k-field" :class="{ wide: !f.half }">
                    <label v-if="f.type === 'switch'" class="k-row">
                        <span class="admin-switch"><input v-model="form[f.key]" type="checkbox" /><span class="admin-switch-slider" /></span>
                        <b class="k-label">{{ f.label }}</b>
                    </label>

                    <template v-else>
                        <label :for="f.key" class="k-label">{{ f.label }}</label>

                        <textarea v-if="f.type === 'textarea'" :id="f.key" v-model="form[f.key]" class="k-input" />

                        <select v-else-if="f.type === 'select'" :id="f.key" v-model="form[f.key]" class="k-input">
                            <option v-if="f.default === undefined" :value="null" disabled>Elige una opción</option>
                            <option v-for="(label, value) in f.options" :key="value" :value="f.key.endsWith('_id') ? Number(value) : value">{{ label }}</option>
                        </select>

                        <template v-else-if="f.type === 'image'">
                            <img v-if="preview || record?.[f.key]" :src="preview ?? image(record?.[f.key])" alt="" style="max-width: 320px; max-height: 180px; border-radius: 12px; object-fit: contain" />
                            <input :id="f.key" type="file" accept="image/jpeg,image/png,image/webp" class="k-input" :disabled="busy" @change="choose(f.key, $event)" />
                        </template>

                        <GalleryField
                            v-else-if="f.type === 'gallery'"
                            :id="f.key"
                            v-model="form[f.key]"
                            v-model:removed="form[`${f.key}_remove`]"
                            v-model:busy="busy"
                            :photos="record?.[f.key] ?? []"
                            :max="f.max ?? 12"
                        />

                        <div v-else-if="f.type === 'prices'" class="k-scroll">
                            <table class="k-table">
                                <thead>
                                    <tr><th>Tamaño</th><th>Precio</th><th>Pelo largo</th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(label, size) in f.sizes" :key="size">
                                        <td><b>{{ label }}</b></td>
                                        <td><input v-model="form[f.key][size]" type="number" min="0" step="0.01" class="k-input" :aria-label="`Precio ${label}`" /></td>
                                        <td><input v-model="form[f.key][`${size}_long`]" type="number" min="0" step="0.01" class="k-input" :aria-label="`Precio ${label}, pelo largo`" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <template v-else>
                            <input
                                :id="f.key"
                                v-model="form[f.key]"
                                class="k-input"
                                :type="f.type === 'money' ? 'number' : f.type"
                                :step="f.type === 'money' ? '0.01' : undefined"
                                :min="f.type === 'money' || f.type === 'number' ? 0 : undefined"
                                :required="f.required"
                                :list="f.suggestions ? `${f.key}-list` : undefined"
                            />
                            <datalist v-if="f.suggestions" :id="`${f.key}-list`"><option v-for="s in f.suggestions" :key="s" :value="s" /></datalist>
                        </template>
                    </template>

                    <small v-if="f.help">{{ f.help }}</small>
                    <p v-if="errorOf(f.key)" class="k-error">{{ errorOf(f.key) }}</p>
                </div>
            </div>

            <div class="k-row" style="justify-content: flex-end">
                <Link :href="url" class="admin-btn admin-btn-secondary">Cancelar</Link>
                <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || busy">{{ form.processing ? 'Guardando…' : 'Guardar' }}</button>
            </div>
        </form>
    </div>
</template>
