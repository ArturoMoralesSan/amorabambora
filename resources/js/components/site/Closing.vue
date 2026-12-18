<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import PawTrail from '@/components/site/PawTrail.vue';

/** Cierre de las páginas del sitio: un mensaje y a dónde seguir. */
defineProps<{ title: string; text: string; href: string; label: string }>();
</script>

<template>
    <section class="s-block s-closing">
        <PawTrail />
        <div class="s-wrap">
            <h2>{{ title }}</h2>
            <p>{{ text }}</p>
            <div>
                <Link href="/reservar" class="s-btn">Reservar</Link>
                <Link :href="href" class="s-link">{{ label }}</Link>
            </div>
        </div>
    </section>
</template>
