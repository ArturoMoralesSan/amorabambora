<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ icon?: Component; text: string; sub?: string }>();
</script>

<template>
    <div class="k-empty">
        <component :is="icon" v-if="icon" :size="26" :stroke-width="1.75" />
        <strong>{{ text }}</strong>
        <span v-if="sub">{{ sub }}</span>
    </div>
</template>
