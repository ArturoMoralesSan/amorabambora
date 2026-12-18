<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { GraduationCap } from 'lucide-vue-next';
import { computed } from 'vue';

import { whatsappUrl } from '@/lib/whatsapp';

/** El entrenamiento no tiene precio de lista ni agenda: se acuerda por WhatsApp. */
const page = usePage();
const url = computed(() => whatsappUrl((page.props.business as Record<string, string>).whatsapp, 'Hola, quiero informes de entrenamiento para mi mascota.'));
</script>

<template>
    <component :is="url ? 'a' : 'div'" :href="url || undefined" target="_blank" rel="noopener" class="s-area training">
        <GraduationCap :stroke-width="1.25" color="#4e3c57" />
        <h3>Entrenamiento y cuidado canino</h3>
        <p>Cuéntanos cómo es tu perro y qué te gustaría que aprendiera; armamos el plan contigo.</p>
        <b v-if="url">Pedir informes por WhatsApp</b>
    </component>
</template>
