import { createInertiaApp } from '@inertiajs/vue3';

import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'AmoraBambora';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),

    layout: (name) => {
        if (name.startsWith('site/')) {
            return SiteLayout;
        }

        if (name.startsWith('auth/')) {
            return AuthLayout;
        }

        return name.startsWith('settings/') ? [AppLayout, SettingsLayout] : AppLayout;
    },

    progress: { color: '#b16f82' },
});

initializeTheme();
initializeFlashToast();
