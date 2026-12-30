<script setup lang="ts">
import BookingDetailDialog from '@/components/BookingDetailDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDate, fmtTime } from '@/lib/format';
import type { Booking, Paginated, Room } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { CalendarDays, ListX, Plus, Repeat } from 'lucide-vue-next';
import { reactive, ref, watch } from 'vue';

const props = defineProps<{
    bookings: Paginated<Booking>;
    filters: { from: string; to: string | null; room: number | null; status: string; q: string; mine: boolean };
    rooms: Room[];
}>();

const f = reactive({ ...props.filters, to: props.filters.to ?? '', room: props.filters.room ?? '' });
const selected = ref<Booking | null>(null);
const open = ref(false);

const apply = useDebounceFn(() => {
    router.get(
        route('bookings.index'),
        { from: f.from, to: f.to || undefined, room: f.room || undefined, status: f.status, q: f.q || undefined, mine: f.mine ? 1 : undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}, 300);
watch(f, apply, { deep: true });

const show = (b: Booking) => {
    selected.value = b;
    open.value = true;
};

/** Gruppiert die Einträge nach Tag. */
function groups(items: Booking[]) {
    const map = new Map<string, Booking[]>();
    for (const b of items) {
        const key = new Date(b.start).toDateString();
        map.set(key, [...(map.get(key) ?? []), b]);
    }
    return [...map.values()];
}
</script>

<template>
    <Head title="Buchungsliste" />
    <AppLayout :breadcrumbs="[{ title: 'Buchungsliste', href: '/buchungen' }]">
        <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <PageHeader title="Buchungsliste" :description="`${bookings.total} Einträge`">
                <Button variant="outline" as-child>
                    <Link :href="route('calendar')"><CalendarDays /> Kalender</Link>
                </Button>
                <Button as-child>
                    <Link :href="route('bookings.create')"><Plus /> Neue Buchung</Link>
                </Button>
            </PageHeader>

            <Card>
                <CardContent class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
                    <div class="grid gap-1.5 lg:col-span-2">
                        <Label for="q">Suche</Label>
                        <Input id="q" v-model="f.q" placeholder="Titel oder Kontakt …" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="from">Von</Label>
                        <Input id="from" v-model="f.from" type="date" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="to">Bis</Label>
                        <Input id="to" v-model="f.to" type="date" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="room">Raum</Label>
                        <NativeSelect id="room" v-model="f.room">
                            <option value="">Alle</option>
                            <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="status">Status</Label>
                        <NativeSelect id="status" v-model="f.status">
                            <option value="active">Aktiv</option>
                            <option value="pending">Wartet auf Freigabe</option>
                            <option value="confirmed">Bestätigt</option>
                            <option value="rejected">Abgelehnt</option>
                            <option value="cancelled">Storniert</option>
                            <option value="all">Alle</option>
                        </NativeSelect>
                    </div>
                    <Label class="flex items-center gap-2 font-normal sm:col-span-2 lg:col-span-6">
                        <Checkbox v-model:checked="f.mine" /> Nur meine Buchungen
                    </Label>
                </CardContent>
            </Card>

            <div v-if="bookings.data.length" class="space-y-4">
                <section v-for="group in groups(bookings.data)" :key="group[0].start">
                    <h2 class="sticky top-0 z-10 mb-2 bg-background/90 py-1 text-sm font-semibold text-muted-foreground backdrop-blur">
                        {{ fmtDate(group[0].start) }}
                    </h2>
                    <Card>
                        <ul class="divide-y">
                            <li v-for="b in group" :key="b.id">
                                <button
                                    class="flex w-full flex-wrap items-center gap-x-4 gap-y-1 p-3 text-left hover:bg-accent/50 sm:flex-nowrap"
                                    @click="show(b)"
                                >
                                    <span class="w-28 shrink-0 text-sm">{{ fmtTime(b.start) }} – {{ fmtTime(b.end) }}</span>
                                    <span class="h-8 w-1 shrink-0 rounded-full max-sm:hidden" :style="{ backgroundColor: b.color }" />
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center gap-1.5 font-medium">
                                            <span class="truncate">{{ b.title }}</span>
                                            <Repeat v-if="b.series_id" class="size-3.5 shrink-0 text-muted-foreground" />
                                        </span>
                                        <span class="block truncate text-xs text-muted-foreground">{{ b.rooms.join(', ') }} · {{ b.creator }}</span>
                                    </span>
                                    <StatusBadge :status="b.status" />
                                </button>
                            </li>
                        </ul>
                    </Card>
                </section>

                <nav v-if="bookings.last_page > 1" class="flex flex-wrap justify-center gap-1">
                    <template v-for="link in bookings.links" :key="link.label">
                        <Button v-if="link.url" :variant="link.active ? 'default' : 'outline'" size="sm" as-child>
                            <Link :href="link.url" preserve-scroll><span v-html="link.label" /></Link>
                        </Button>
                    </template>
                </nav>
            </div>
            <EmptyState v-else :icon="ListX" title="Keine Buchungen gefunden" description="Passe die Filter an oder lege eine neue Buchung an." />
        </div>
        <BookingDetailDialog v-model:open="open" :booking="selected" @changed="router.reload()" />
    </AppLayout>
</template>
