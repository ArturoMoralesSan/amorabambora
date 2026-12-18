<script setup lang="ts">
import { router, usePage, usePoll } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { Bell } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import { dateTime } from '@/lib/format';

type Item = { id: string; data: { title: string; message: string; url: string }; read_at: string | null; created_at: string };

const page = usePage();
const summary = computed(() => page.props.notifications as { unread: number; items: Item[] } | null);
const unread = computed(() => summary.value?.unread ?? 0);
const items = computed(() => summary.value?.items ?? []);

const open = ref(false);
const root = ref<HTMLElement | null>(null);
onClickOutside(root, () => (open.value = false));

// Revisa avisos nuevos cada 30 s sin recargar la página.
usePoll(30000, { only: ['notifications'] });

const seen = new Set(items.value.map((n) => n.id));
watch(items, (list) => {
    list.filter((n) => !seen.has(n.id) && !n.read_at).forEach((n) => toast.info(n.data.title, { description: n.data.message }));
    list.forEach((n) => seen.add(n.id));
});

const go = (n: Item) => {
    open.value = false;
    router.post(`/admin/notifications/${n.id}/read`, { go: 1 });
};

const readAll = () => router.post('/admin/notifications/read-all', {}, { preserveScroll: true, preserveState: true });
</script>

<template>
    <div v-if="summary" ref="root" class="relative">
        <button
            type="button"
            class="relative flex h-9 w-9 items-center justify-center rounded-[10px] hover:bg-sidebar-accent"
            :aria-label="`Notificaciones (${unread} sin leer)`"
            :aria-expanded="open"
            @click="open = !open"
        >
            <Bell class="h-5 w-5" />
            <span
                v-if="unread"
                class="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[11px] font-semibold text-white"
            >
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </button>

        <div
            v-if="open"
            class="absolute right-0 z-50 mt-2 w-[360px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-[12px] border bg-popover text-popover-foreground shadow-lg"
        >
            <div class="flex items-center justify-between border-b px-4 py-3">
                <span class="font-semibold">Notificaciones</span>
                <button v-if="unread" type="button" class="text-xs text-primary hover:underline" @click="readAll">Marcar todas como leídas</button>
            </div>

            <div class="max-h-[420px] overflow-y-auto">
                <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-muted-foreground">No tienes notificaciones.</p>

                <button
                    v-for="n in items"
                    :key="n.id"
                    type="button"
                    class="block w-full border-b px-4 py-3 text-left last:border-b-0 hover:bg-accent"
                    :class="{ 'opacity-70': n.read_at }"
                    @click="go(n)"
                >
                    <span class="flex items-center gap-2 text-sm font-semibold">
                        <i v-if="!n.read_at" class="h-2 w-2 rounded-full bg-primary" />{{ n.data.title }}
                    </span>
                    <span class="block text-sm">{{ n.data.message }}</span>
                    <span class="mt-1 block text-xs text-muted-foreground">{{ dateTime(n.created_at) }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
