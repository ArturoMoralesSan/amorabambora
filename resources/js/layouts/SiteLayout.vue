<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Facebook, Instagram, Menu, Music2, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import { Toaster } from '@/components/ui/sonner';
import { useReveal } from '@/composables/useReveal';
import { whatsappUrl } from '@/lib/whatsapp';

const page = usePage();
const business = computed(() => page.props.business as Record<string, string>);
const user = computed(() => (page.props.auth as { user: unknown }).user);
const path = computed(() => page.url.split('?')[0]);

useReveal();

const open = ref(false);
watch(path, () => (open.value = false));

const links = [
    ['/servicios', 'Servicios y precios'],
    ['/productos', 'Productos'],
    ['/ofertas', 'Ofertas'],
    ['/acerca', 'Acerca de'],
];

/** En el pie no va "Acerca de"; sigue en el menú de arriba. */
const footerLinks = links.filter(([href]) => href !== '/acerca');

const whatsapp = computed(() => whatsappUrl(business.value.whatsapp));

const social = computed(() =>
    [
        { label: 'Instagram', url: business.value.instagram, icon: Instagram },
        { label: 'Facebook', url: business.value.facebook, icon: Facebook },
        { label: 'TikTok', url: business.value.tiktok, icon: Music2 },
    ].filter((s) => s.url),
);
</script>

<template>
    <div class="site">
        <header class="s-header">
            <div class="s-wrap">
                <Link href="/" class="s-brand"><img src="/images/logo.png" alt="" />{{ business.business_name }}</Link>

                <button type="button" class="s-menu" :aria-expanded="open" aria-label="Menú" @click="open = !open">
                    <component :is="open ? X : Menu" :size="26" />
                </button>

                <nav class="s-nav" :class="{ open }">
                    <Link v-for="[href, label] in links" :key="href" :href="href" :class="{ on: path === href }">{{ label }}</Link>
                    <Link v-if="user" href="/admin/dashboard">Panel</Link>
                    <Link href="/reservar" class="s-btn">Reservar</Link>
                </nav>
            </div>
        </header>

        <main><slot /></main>

        <footer class="s-footer">
            <div class="s-wrap">
                <div class="s-footer-brand">
                    <img loading="lazy" decoding="async" src="/images/logo.png" alt="" />
                    <div>
                        <p class="s-brand">{{ business.business_name }}</p>
                        <p>{{ business.tagline }}</p>
                        <div v-if="social.length" class="s-social">
                            <a v-for="n in social" :key="n.label" :href="n.url" target="_blank" rel="noopener" :aria-label="n.label" :title="n.label"><component :is="n.icon" :size="22" /></a>
                        </div>
                    </div>
                </div>

                <div v-if="business.address || business.phone || business.email || business.hours">
                    <h3>Contacto</h3>
                    <ul>
                        <li v-if="business.address">
                            <a v-if="business.maps_url" :href="business.maps_url" target="_blank" rel="noopener">{{ business.address }}</a>
                            <template v-else>{{ business.address }}</template>
                        </li>
                        <li v-if="business.phone"><a :href="`tel:${business.phone}`">{{ business.phone }}</a></li>
                        <li v-if="business.email"><a :href="`mailto:${business.email}`">{{ business.email }}</a></li>
                        <li v-if="business.hours">{{ business.hours }}</li>
                    </ul>
                </div>

                <div>
                    <h3>Enlaces</h3>
                    <ul>
                        <li v-for="[href, label] in footerLinks" :key="href"><Link :href="href">{{ label }}</Link></li>
                        <li v-if="!user"><Link href="/login">Acceso del personal</Link></li>
                    </ul>
                </div>

                <p class="s-copy">© {{ new Date().getFullYear() }} {{ business.business_name }}</p>
            </div>
        </footer>

        <a v-if="whatsapp" :href="whatsapp" class="s-whatsapp" target="_blank" rel="noopener" aria-label="Escríbenos por WhatsApp" title="Escríbenos por WhatsApp">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true">
                <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
            </svg>
        </a>
        <Toaster />
    </div>
</template>
