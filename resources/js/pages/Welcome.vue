<script setup lang="ts">
import BookingCalendar from '@/components/BookingCalendar.vue';
import PageContent from '@/components/PageContent.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useWholeHouseColor } from '@/composables/useWholeHouseColor';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { fmtMoney, fmtPeriod, hhmm, isoDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { RenderedPage, Room, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, CalendarPlus, CalendarSync, Home, MapPin, MousePointerClick, Users } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    page: RenderedPage;
    rooms: Room[];
    clubs: { name: string; color: string; url: string }[];
    address: string | null;
    wholeHousePrice: { hour: string | null; day: string | null };
}>();

const shared = usePage<SharedData>();
const { color: houseColor, tint: houseTint } = useWholeHouseColor();
const filter = ref<number[]>([]);
const selected = ref<{ title: string; start: string; end: string; rooms: string[] } | null>(null);
const detailOpen = ref(false);

function toggle(id: number) {
    filter.value = filter.value.includes(id) ? filter.value.filter((r) => r !== id) : [...filter.value, id];
}

function onSelect({ start, end }: { start: Date; end: Date }) {
    router.get(route('public.request'), {
        start_date: isoDate(start),
        start_time: hhmm(start),
        end_date: isoDate(end),
        end_time: hhmm(end),
        ...(filter.value.length === 1 ? { room: filter.value[0] } : {}),
    });
}

function onEvent(item: { title: string; start: string; end: string; rooms: string[] }) {
    selected.value = item;
    detailOpen.value = true;
}

const priceText = (r: { price_per_hour?: string | null; price_per_day?: string | null }) =>
    [r.price_per_hour ? `${fmtMoney(r.price_per_hour)} / Std.` : null, r.price_per_day ? `${fmtMoney(r.price_per_day)} / Tag` : null]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <Head title="Belegung & Anfrage" />
    <PublicLayout>
        <!-- Vorstellung (Verwaltung → Seiten → Startseite) -->
        <section class="mb-10 overflow-hidden rounded-2xl border bg-card">
            <div v-if="page.cover" class="relative aspect-[21/9] max-h-[420px] w-full overflow-hidden bg-muted">
                <img :src="page.cover.url" :alt="shared.props.houseName" class="size-full object-cover" />
                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent" />
                <div class="absolute inset-x-0 bottom-0 p-6 text-white sm:p-8">
                    <p class="text-sm font-medium text-white/80">{{ page.title }}</p>
                    <h1 class="break-words text-3xl font-extrabold tracking-[-0.04em] drop-shadow sm:text-5xl">{{ shared.props.houseName }}</h1>
                </div>
            </div>
            <div class="grid gap-6 p-6 sm:p-8 lg:grid-cols-[1fr_auto] lg:items-end">
                <div class="space-y-3">
                    <template v-if="!page.cover">
                        <p class="text-sm font-medium text-primary">{{ page.title }}</p>
                        <h1 class="break-words text-3xl font-extrabold tracking-[-0.04em] sm:text-5xl">{{ shared.props.houseName }}</h1>
                    </template>
                    <p v-if="page.intro" class="max-w-2xl whitespace-pre-line text-muted-foreground">{{ page.intro }}</p>
                    <p v-if="props.address" class="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <MapPin class="size-4" /> {{ props.address }}
                    </p>
                </div>
                <Button size="lg" as-child class="shadow-lg shadow-primary/25">
                    <Link :href="route('public.request')"><CalendarPlus /> Termin anfragen</Link>
                </Button>
            </div>
            <div v-if="page.blocks.length" class="border-t p-6 sm:p-8">
                <PageContent :blocks="page.blocks" class="mx-auto max-w-3xl" />
            </div>
        </section>

        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-xl font-semibold">Belegungsplan</h2>
            <a
                :href="route('feeds.public').replace(/^https?:\/\//, 'webcal://')"
                class="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                title="Belegung in deiner Kalender-App abonnieren (Apple, Outlook …)"
            >
                <CalendarSync class="size-4" /> Kalender abonnieren
            </a>
        </div>

        <Card class="overflow-hidden">
            <CardContent class="space-y-4 p-4 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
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
                    <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <MousePointerClick class="size-4" /> Freien Zeitraum markieren, um direkt anzufragen
                    </p>
                </div>

                <BookingCalendar :url="route('public.events')" :room-filter="filter" selectable @select="onSelect" @event-click="onEvent" />
            </CardContent>
        </Card>

        <section class="mt-12 space-y-4">
            <h2 class="text-xl font-semibold">Unsere Räume</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <component
                    :is="room.url ? Link : 'div'"
                    v-for="room in rooms"
                    :key="room.id"
                    :href="room.url ?? undefined"
                    class="group block rounded-xl"
                >
                    <Card class="h-full transition group-hover:border-primary/40 group-hover:shadow-md">
                        <CardContent class="space-y-2 p-5">
                            <div class="flex items-center gap-2">
                                <span class="size-3 rounded-full" :style="{ backgroundColor: room.color }" />
                                <h3 class="font-medium">{{ room.name }}</h3>
                                <ArrowRight v-if="room.url" class="ml-auto size-4 text-muted-foreground transition group-hover:translate-x-0.5" />
                            </div>
                            <p v-if="room.description" class="text-sm text-muted-foreground">{{ room.description }}</p>
                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                                <span v-if="room.capacity" class="inline-flex items-center gap-1"
                                    ><Users class="size-4" /> bis {{ room.capacity }} Personen</span
                                >
                                <span v-if="priceText(room)">{{ priceText(room) }}</span>
                            </div>
                        </CardContent>
                    </Card>
                </component>
                <Card :style="{ borderColor: houseTint(0.3), backgroundColor: houseTint(0.05) }">
                    <CardContent class="space-y-2 p-5">
                        <div class="flex items-center gap-2">
                            <Home class="size-4" :style="{ color: houseColor }" />
                            <h3 class="font-medium">Ganzes Vereinsheim</h3>
                        </div>
                        <p class="text-sm text-muted-foreground">Alle Räume exklusiv – ideal für Feiern und Veranstaltungen.</p>
                        <p
                            v-if="priceText({ price_per_hour: wholeHousePrice.hour, price_per_day: wholeHousePrice.day })"
                            class="text-sm text-muted-foreground"
                        >
                            {{ priceText({ price_per_hour: wholeHousePrice.hour, price_per_day: wholeHousePrice.day }) }}
                        </p>
                    </CardContent>
                </Card>
            </div>
        </section>

        <section v-if="clubs.length" class="mt-12 space-y-4">
            <h2 class="text-xl font-semibold">Die Vereine im Haus</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <Link v-for="club in clubs" :key="club.url" :href="club.url" class="group">
                    <Card class="transition group-hover:border-primary/40 group-hover:shadow-md">
                        <CardContent class="flex items-center gap-3 p-5">
                            <span class="size-3 rounded-full" :style="{ backgroundColor: club.color }" />
                            <span class="font-medium">{{ club.name }}</span>
                            <ArrowRight class="ml-auto size-4 text-muted-foreground transition group-hover:translate-x-0.5" />
                        </CardContent>
                    </Card>
                </Link>
            </div>
        </section>

        <Dialog v-model:open="detailOpen">
            <DialogContent v-if="selected" class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{{ selected.title }}</DialogTitle>
                    <DialogDescription>{{ fmtPeriod(selected.start, selected.end) }}</DialogDescription>
                </DialogHeader>
                <p class="text-sm">{{ selected.rooms.join(', ') }}</p>
                <DialogFooter>
                    <Button variant="outline" @click="detailOpen = false">Schließen</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </PublicLayout>
</template>
