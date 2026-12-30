<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDateTime } from '@/lib/format';
import type { Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    logs: Paginated<{
        id: number;
        action: string;
        user: string | null;
        subject_id: number | null;
        details: Record<string, unknown> | null;
        created_at: string;
    }>;
}>();

const labels: Record<string, string> = {
    'booking.created': 'Buchung angelegt',
    'series.created': 'Serie angelegt',
    'booking.updated': 'Buchung geändert',
    'booking.approved': 'Zustimmung erteilt',
    'booking.rejected': 'Buchung abgelehnt',
    'booking.cancelled': 'Buchung storniert',
    'request.accepted': 'Anfrage angenommen',
    'request.declined': 'Anfrage abgelehnt',
    'mail_template.updated': 'Mail-Vorlage geändert',
    'mail_template.reset': 'Mail-Vorlage zurückgesetzt',
    'request.received': 'Gast-Anfrage eingegangen',
    'page.created': 'Seite angelegt',
    'page.updated': 'Seite geändert',
    'page.deleted': 'Seite gelöscht',
    'media.uploaded': 'Bilder hochgeladen',
    'club.created': 'Verein angelegt',
    'club.reordered': 'Vereine umsortiert',
    'room.reordered': 'Räume umsortiert',
    'club.updated': 'Verein geändert',
    'club.deleted': 'Verein gelöscht',
    'club.feed_regenerated': 'Kalender-Link zurückgesetzt',
    'room.created': 'Raum angelegt',
    'room.updated': 'Raum geändert',
    'room.deleted': 'Raum gelöscht',
    'invitation.sent': 'Einladung verschickt',
    'invitation.accepted': 'Einladung angenommen',
    'password.removed': 'Passwort entfernt',
    'user.updated': 'Benutzer geändert',
    'user.deleted': 'Benutzer gelöscht',
    'settings.updated': 'Einstellungen geändert',
    'demo.loaded': 'Demo-Daten geladen',
    'demo.deleted': 'Demo-Daten gelöscht',
    'update.started': 'Update gestartet',
    'social.linked': 'Konto verknüpft',
    'social.unlinked': 'Verknüpfung entfernt',
};

const detail = (d: Record<string, unknown> | null) =>
    d
        ? Object.entries(d)
              .filter(([, v]) => v !== null && v !== '' && !(Array.isArray(v) && !v.length))
              .map(([k, v]) => `${k}: ${Array.isArray(v) ? v.join(', ') : v}`)
              .join(' · ')
        : '';
</script>

<template>
    <Head title="Protokoll" />
    <AppLayout :breadcrumbs="[{ title: 'Protokoll', href: '/admin/protokoll' }]">
        <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <PageHeader title="Protokoll" description="Nachvollziehbar: wer hat wann was geändert (Einträge werden nach 2 Jahren gelöscht)." />
            <Card>
                <ul class="divide-y text-sm">
                    <li v-for="l in logs.data" :key="l.id" class="flex flex-col gap-0.5 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                        <span class="w-40 shrink-0 text-muted-foreground">{{ fmtDateTime(l.created_at) }}</span>
                        <span class="w-48 shrink-0 font-medium">{{ labels[l.action] ?? l.action }}</span>
                        <span class="w-36 shrink-0">{{ l.user ?? 'System/Gast' }}</span>
                        <span class="min-w-0 flex-1 truncate text-muted-foreground">{{ detail(l.details) }}</span>
                    </li>
                </ul>
            </Card>
            <nav v-if="logs.last_page > 1" class="flex flex-wrap justify-center gap-1">
                <template v-for="link in logs.links" :key="link.label">
                    <Button v-if="link.url" :variant="link.active ? 'default' : 'outline'" size="sm" as-child>
                        <Link :href="link.url"><span v-html="link.label" /></Link>
                    </Button>
                </template>
            </nav>
        </div>
    </AppLayout>
</template>
