<script setup lang="ts">
import BookingDetailDialog from '@/components/BookingDetailDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtPeriod } from '@/lib/format';
import type { Booking, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarCheck, CalendarDays, CheckCheck, Clock, Globe, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    stats: {
        today: number;
        week: number;
        pendingApprovals: number | null;
        externalPending: number | null;
        myBookings: number;
        myPending: number;
    };
    upcoming: Booking[];
    mine: Booking[];
}>();

const page = usePage<SharedData>();
const firstName = computed(() => page.props.auth.user?.name.split(' ')[0]);
const selected = ref<Booking | null>(null);
const open = ref(false);
const show = (b: Booking) => {
    selected.value = b;
    open.value = true;
};

// The labels continue the number above them, as in "1 Belegung heute"
const plural = (count: number, one: string, many: string) => (count === 1 ? one : many);

const tiles = computed(() => {
    const { today, week, pendingApprovals, externalPending, myBookings, myPending } = props.stats;
    const external = externalPending ?? 0;

    return [
        { label: plural(today, 'Belegung heute', 'Belegungen heute'), value: today, icon: CalendarCheck, href: route('calendar') },
        { label: 'diese Woche', value: week, icon: CalendarDays, href: route('calendar') },
        ...(pendingApprovals !== null
            ? [
                  {
                      label: plural(pendingApprovals, 'wartet auf Freigabe', 'warten auf Freigabe'),
                      value: pendingApprovals,
                      icon: CheckCheck,
                      href: route('approvals.index'),
                  },
                  {
                      label: plural(external, 'davon Gast-Anfrage', 'davon Gast-Anfragen'),
                      value: external,
                      icon: Globe,
                      href: route('approvals.index'),
                  },
              ]
            : [
                  {
                      label: plural(myBookings, 'Buchung von mir', 'Buchungen von mir'),
                      value: myBookings,
                      icon: CalendarCheck,
                      href: route('bookings.index', { mine: 1 }),
                  },
                  {
                      label: 'vorgemerkt',
                      value: myPending,
                      icon: Clock,
                      href: route('bookings.index', { mine: 1, status: 'pending' }),
                  },
              ]),
    ];
});
</script>

<template>
    <Head title="Übersicht" />
    <AppLayout :breadcrumbs="[{ title: 'Übersicht', href: '/dashboard' }]">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="`Hallo ${firstName}!`" description="Hier ist der aktuelle Stand im Vereinsheim.">
                <Button as-child>
                    <Link :href="route('bookings.create')"><Plus /> Neue Buchung</Link>
                </Button>
            </PageHeader>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Link v-for="t in tiles" :key="t.label" :href="t.href" class="group">
                    <Card class="h-full transition group-hover:border-primary/40 group-hover:shadow-md">
                        <CardContent class="flex items-center gap-4 p-4">
                            <span class="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                ><component :is="t.icon" class="size-5"
                            /></span>
                            <div>
                                <p class="text-4xl font-extrabold leading-none tracking-[-0.03em]">{{ t.value }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">{{ t.label }}</p>
                            </div>
                        </CardContent>
                    </Card>
                </Link>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader class="flex-row items-center justify-between space-y-0">
                        <CardTitle class="text-base">Nächste Belegungen</CardTitle>
                        <Button variant="ghost" size="sm" as-child><Link :href="route('calendar')">Zum Plan</Link></Button>
                    </CardHeader>
                    <CardContent>
                        <ul v-if="upcoming.length" class="divide-y">
                            <li v-for="b in upcoming" :key="b.id">
                                <button class="flex w-full items-center gap-3 py-2.5 text-left hover:bg-accent/50" @click="show(b)">
                                    <span class="h-9 w-1 shrink-0 rounded-full" :style="{ backgroundColor: b.color }" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium">{{ b.title }}</span>
                                        <span class="block truncate text-xs text-muted-foreground"
                                            >{{ fmtPeriod(b.start, b.end) }} · {{ b.rooms.join(', ') }}</span
                                        >
                                    </span>
                                    <StatusBadge v-if="b.status === 'pending'" :status="b.status" />
                                </button>
                            </li>
                        </ul>
                        <EmptyState v-else :icon="CalendarDays" title="Keine anstehenden Belegungen" />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="flex-row items-center justify-between space-y-0">
                        <CardTitle class="text-base">Meine Buchungen</CardTitle>
                        <Button variant="ghost" size="sm" as-child><Link :href="route('bookings.index', { mine: 1 })">Alle</Link></Button>
                    </CardHeader>
                    <CardContent>
                        <ul v-if="mine.length" class="divide-y">
                            <li v-for="b in mine" :key="b.id">
                                <button class="flex w-full items-center gap-3 py-2.5 text-left hover:bg-accent/50" @click="show(b)">
                                    <span class="h-9 w-1 shrink-0 rounded-full" :style="{ backgroundColor: b.color }" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium">{{ b.title }}</span>
                                        <span class="block truncate text-xs text-muted-foreground">{{ fmtPeriod(b.start, b.end) }}</span>
                                    </span>
                                    <StatusBadge :status="b.status" />
                                </button>
                            </li>
                        </ul>
                        <EmptyState v-else :icon="Plus" title="Noch keine eigenen Buchungen" description="Lege deine erste Belegung an.">
                            <Button size="sm" class="mt-2" as-child><Link :href="route('bookings.create')">Buchung anlegen</Link></Button>
                        </EmptyState>
                    </CardContent>
                </Card>
            </div>
        </div>
        <BookingDetailDialog v-model:open="open" :booking="selected" @changed="router.reload()" />
    </AppLayout>
</template>
