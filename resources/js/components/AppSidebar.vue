<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    CheckCheck,
    DoorOpen,
    Download,
    FileText,
    Globe,
    History,
    Landmark,
    LayoutGrid,
    List,
    Mail,
    Plus,
    Settings2,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user?.is_admin ?? false);
const canApprove = computed(() => page.props.auth.user?.can_approve ?? false);

const mainItems = computed<NavItem[]>(() => [
    { title: 'Übersicht', href: route('dashboard'), icon: LayoutGrid },
    { title: 'Belegungsplan', href: route('calendar'), icon: CalendarDays },
    { title: 'Buchungsliste', href: route('bookings.index'), icon: List },
    { title: 'Neue Buchung', href: route('bookings.create'), icon: Plus },
]);

const approvalItems = computed<NavItem[]>(() => [
    { title: 'Freigaben', href: route('approvals.index'), icon: CheckCheck, badge: page.props.counts?.pendingApprovals || undefined },
]);

const adminItems = computed<NavItem[]>(() => [
    { title: 'Vereine', href: route('admin.clubs.index'), icon: Landmark },
    { title: 'Räume', href: route('admin.rooms.index'), icon: DoorOpen },
    { title: 'Benutzer', href: route('admin.users.index'), icon: Users },
    { title: 'Seiten', href: route('admin.pages.index'), icon: FileText },
    { title: 'E-Mail-Vorlagen', href: route('admin.mail-templates.index'), icon: Mail },
    { title: 'Einstellungen', href: route('admin.settings.edit'), icon: Settings2 },
    ...(page.props.updates
        ? [{ title: 'Updates', href: route('admin.updates.index'), icon: Download, badge: page.props.updates.available ? 1 : undefined }]
        : []),
    { title: 'Protokoll', href: route('admin.activity'), icon: History },
]);

const footerItems: NavItem[] = [{ title: 'Öffentliche Ansicht', href: '/', icon: Globe }];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain label="Buchungen" :items="mainItems" />
            <NavMain v-if="canApprove" label="Genehmigung" :items="approvalItems" />
            <NavMain v-if="isAdmin" label="Verwaltung" :items="adminItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavMain label="" :items="footerItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
