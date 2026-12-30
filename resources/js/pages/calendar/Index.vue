<script setup lang="ts">
import BookingCalendar from '@/components/BookingCalendar.vue';
import BookingDetailDialog from '@/components/BookingDetailDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useWholeHouseColor } from '@/composables/useWholeHouseColor';
import AppLayout from '@/layouts/AppLayout.vue';
import { hhmm, isoDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Booking, Room } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { List, Plus } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{ rooms: Room[] }>();
const { color: houseColor } = useWholeHouseColor();

const initialDate = new URLSearchParams(window.location.search).get('date') ?? undefined;
const filter = ref<number[]>([]);
const showInactive = ref(false);
const selected = ref<Booking | null>(null);
const open = ref(false);
const cal = ref<InstanceType<typeof BookingCalendar> | null>(null);

function toggle(id: number) {
    filter.value = filter.value.includes(id) ? filter.value.filter((r) => r !== id) : [...filter.value, id];
}

function onSelect({ start, end }: { start: Date; end: Date }) {
    router.get(route('bookings.create'), {
        start_date: isoDate(start),
        start_time: hhmm(start),
        end_date: isoDate(end),
        end_time: hhmm(end),
        ...(filter.value.length === 1 ? { room: filter.value[0] } : {}),
    });
}

function onEvent(item: unknown) {
    selected.value = item as Booking;
    open.value = true;
}
</script>

<template>
    <Head title="Belegungsplan" />
    <AppLayout :breadcrumbs="[{ title: 'Belegungsplan', href: '/belegungsplan' }]">
        <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <PageHeader title="Belegungsplan" description="Zeitraum im Kalender markieren, um eine Buchung anzulegen.">
                <Button variant="outline" as-child>
                    <Link :href="route('bookings.index')"><List /> Liste</Link>
                </Button>
                <Button as-child>
                    <Link :href="route('bookings.create')"><Plus /> Neue Buchung</Link>
                </Button>
            </PageHeader>

            <Card>
                <CardContent class="space-y-4 p-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :class="
                                    cn(
                                        'rounded-full border px-3 py-1 text-sm transition',
                                        !filter.length ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent',
                                    )
                                "
                                @click="filter = []"
                            >
                                Alle Räume
                            </button>
                            <button
                                v-for="room in rooms"
                                :key="room.id"
                                type="button"
                                :class="
                                    cn(
                                        'inline-flex items-center gap-2 rounded-full border px-3 py-1 text-sm transition',
                                        filter.includes(room.id) ? 'border-primary bg-primary/10' : 'hover:bg-accent',
                                    )
                                "
                                @click="toggle(room.id)"
                            >
                                <span class="size-2.5 rounded-full" :style="{ backgroundColor: room.color }" />
                                {{ room.name }}
                            </button>
                        </div>
                        <div class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                            <span class="flex items-center gap-1.5"
                                ><span class="size-3 rounded-sm" :style="{ backgroundColor: houseColor }" /> Ganzes Haus</span
                            >
                            <span class="flex items-center gap-1.5"
                                ><span class="size-3 rounded-sm border-2 border-dashed border-muted-foreground" /> wartet auf Freigabe</span
                            >
                            <Label class="flex items-center gap-2 text-xs font-normal">
                                <Checkbox v-model:checked="showInactive" class="size-4" /> Stornierte/abgelehnte zeigen
                            </Label>
                        </div>
                    </div>
                    <BookingCalendar
                        ref="cal"
                        :url="route('calendar.events')"
                        :room-filter="filter"
                        :include-inactive="showInactive"
                        :initial-date="initialDate"
                        selectable
                        @select="onSelect"
                        @event-click="onEvent"
                    />
                </CardContent>
            </Card>
        </div>
        <BookingDetailDialog v-model:open="open" :booking="selected" @changed="cal?.refetch()" />
    </AppLayout>
</template>
