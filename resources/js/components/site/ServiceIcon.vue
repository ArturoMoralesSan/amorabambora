<script setup lang="ts">
import { Scissors } from 'lucide-vue-next';

defineProps<{ category: string }>();
</script>

<template>
    <Scissors v-if="category === 'grooming'" :stroke-width="1.25" color="#4e3c57" />
    <img v-else loading="lazy" decoding="async" :src="category === 'hotel' ? '/images/hotel.png' : '/images/guarderia.png'" alt="" />
</template>
