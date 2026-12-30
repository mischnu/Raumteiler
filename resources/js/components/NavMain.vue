<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuBadge, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps<{
    label: string;
    items: NavItem[];
}>();

const page = usePage();
const pathOf = (href: string) => new URL(href, window.location.origin).pathname;

/** Exakter Treffer hat Vorrang, sonst längster passender Pfad-Präfix. */
const isActive = (href: string) => {
    const current = page.url.split('?')[0];
    const paths = props.items.map((i) => pathOf(i.href));
    if (paths.includes(current)) return pathOf(href) === current;
    const prefixes = paths.filter((p) => current.startsWith(p + '/')).sort((a, b) => b.length - a.length);
    return prefixes[0] === pathOf(href);
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ label }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton as-child :is-active="isActive(item.href)" :tooltip="item.title">
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
                <SidebarMenuBadge
                    v-if="item.badge"
                    class="rounded-full bg-primary px-1.5 text-primary-foreground peer-hover/menu-button:text-primary-foreground peer-data-[active=true]/menu-button:text-primary-foreground"
                >
                    {{ item.badge }}
                </SidebarMenuBadge>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
