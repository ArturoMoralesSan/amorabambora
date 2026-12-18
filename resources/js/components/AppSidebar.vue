<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import {
    BookOpen,
    Boxes,
    Calculator,
    CalendarDays,
    CalendarPlus,
    ClipboardList,
    Coffee,
    CreditCard,
    Image,
    Images,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    Package,
    PawPrint,
    Receipt,
    ScanBarcode,
    Scissors,
    Settings,
    Shield,
    ShoppingCart,
    Tag,
    Ticket,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

import admin from '@/routes/admin';
import type { NavItem } from '@/types';

interface MenuLink {
    id: number;
    menu_id: number;
    name: string;
    icon: string | null;
    order: number;
    route: string | null;
    url: string;
    permission_id: number | null;
}

interface Menu {
    id: number;
    icon: string | null;
    name: string;
    order: number;
    route: string | null;
    url: string | null;
    is_submenu: boolean;
    links: MenuLink[];
}

const page = usePage();

const menus = page.props.menus as Menu[];

/** Íconos que puede usar el menú (columna `icon` de menus y links). */
const icons: Record<string, LucideIcon> = {
    BookOpen,
    Boxes,
    Calculator,
    CalendarDays,
    CalendarPlus,
    ClipboardList,
    Coffee,
    CreditCard,
    Image,
    Images,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    Package,
    PawPrint,
    Receipt,
    ScanBarcode,
    Scissors,
    Settings,
    Shield,
    ShoppingCart,
    Tag,
    Ticket,
    Users,
};

function getIcon(icon: string | null) {
    if (!icon) {
        return LayoutGrid;
    }

    return icons[icon] ?? LayoutGrid;
}

const mainNavItems: NavItem[] = menus.map((menu) => {
    if (menu.is_submenu) {
        return {
            title: menu.name,
            icon: getIcon(menu.icon),

            children: menu.links.map((link) => ({
                title: link.name,
                href: link.url,
                icon: link.icon
                    ? getIcon(link.icon)
                    : undefined,
            })),
        };
    }

    return {
        title: menu.name,
        href: menu.url ?? '#',
        icon: getIcon(menu.icon),
    };
});

</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                    >
                        <Link :href="admin.dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>