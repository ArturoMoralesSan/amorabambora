<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

defineProps<{ title?: string; description?: string }>();

const year = new Date().getFullYear();
const appName = usePage().props.name as string;
</script>

<template>
    <main class="auth-page">
        <div class="auth-inner">
            <Link href="/" class="auth-brand">
                <img src="/images/logo.png" alt="" />
                <span>{{ appName }}</span>
            </Link>

            <Card class="auth-card">
                <CardHeader class="auth-card-header">
                    <CardTitle as="h1" class="auth-card-title">{{ title }}</CardTitle>
                    <CardDescription class="auth-card-description">{{ description }}</CardDescription>
                </CardHeader>

                <CardContent class="auth-card-content">
                    <slot />
                </CardContent>
            </Card>

            <p class="auth-foot">© {{ year }} {{ appName }}</p>
        </div>
    </main>
</template>

<style scoped>
.auth-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    margin-bottom: 18px;
    color: #4e3c57;
    font-family: 'Bricolage Grotesque', Inter, sans-serif;
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -0.03em;
}

.auth-brand img {
    height: 84px;
}
</style>
