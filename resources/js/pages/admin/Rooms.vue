<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import { useDragSort } from '@/composables/useDragSort';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtMoney } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, DoorOpen, EyeOff, GripVertical, Landmark, Lock, Pencil, Plus, Share2, Trash2, Users } from 'lucide-vue-next';
import { ref } from 'vue';

const confirm = useConfirm();

interface AdminRoom {
    id: number;
    club_id: number | null;
    club: { id: number; name: string; short_name: string | null } | null;
    name: string;
    description: string | null;
    capacity: number | null;
    color: string;
    price_per_hour: string | null;
    price_per_day: string | null;
    is_active: boolean;
    bookable_by_guests: boolean;
    bookable_by_other_clubs: boolean;
    sort_order: number;
    bookings_count: number;
}

const props = defineProps<{ rooms: AdminRoom[]; clubs: { id: number; name: string; short_name: string | null }[] }>();

const {
    items: sorted,
    dragging,
    handlers,
    move,
} = useDragSort(
    () => props.rooms,
    () => route('admin.rooms.reorder'),
);
const open = ref(false);
const editing = ref<AdminRoom | null>(null);
const palette = ['#2563eb', '#059669', '#d97706', '#dc2626', '#db2777', '#0891b2', '#65a30d', '#475569'];

const form = useForm({
    club_id: '' as number | '',
    name: '',
    description: '',
    capacity: null as number | null,
    color: palette[0],
    price_per_hour: '' as string | number,
    price_per_day: '' as string | number,
    is_active: true as boolean,
    bookable_by_guests: true as boolean,
    bookable_by_other_clubs: true as boolean,
    sort_order: 0,
});

function edit(room: AdminRoom | null) {
    editing.value = room;
    form.clearErrors();
    form.defaults({
        club_id: room?.club_id ?? '',
        name: room?.name ?? '',
        description: room?.description ?? '',
        capacity: room?.capacity ?? null,
        color: room?.color ?? palette[0],
        price_per_hour: room?.price_per_hour ?? '',
        price_per_day: room?.price_per_day ?? '',
        is_active: room?.is_active ?? true,
        bookable_by_guests: room?.bookable_by_guests ?? true,
        bookable_by_other_clubs: room?.bookable_by_other_clubs ?? true,
        sort_order: room?.sort_order ?? 0,
    });
    form.reset();
    open.value = true;
}

function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({
        ...d,
        club_id: d.club_id === '' ? null : d.club_id,
        price_per_hour: d.price_per_hour === '' ? null : d.price_per_hour,
        price_per_day: d.price_per_day === '' ? null : d.price_per_day,
    }));
    if (editing.value) form.put(route('admin.rooms.update', editing.value.id), opts);
    else form.post(route('admin.rooms.store'), opts);
}

async function destroy(room: AdminRoom) {
    const ok = await confirm({
        title: `Raum „${room.name}“ löschen?`,
        description: 'Hat der Raum Buchungen, wird er stattdessen deaktiviert.',
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (ok) {
        router.delete(route('admin.rooms.destroy', room.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Räume" />
    <AppLayout :breadcrumbs="[{ title: 'Räume', href: '/admin/raeume' }]">
        <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <PageHeader
                title="Räume"
                description="Räume, Kapazitäten und Preise verwalten. „Ganzes Vereinsheim“ belegt automatisch alle aktiven Räume. Reihenfolge per Ziehen ändern – sie gilt auch auf der Startseite."
            >
                <Button @click="edit(null)"><Plus /> Raum anlegen</Button>
            </PageHeader>

            <div v-if="rooms.length" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Card
                    v-for="(room, i) in sorted"
                    :key="room.id"
                    v-bind="handlers(room.id)"
                    :class="[dragging === room.id ? 'opacity-40 ring-2 ring-primary' : !room.is_active ? 'opacity-60' : '', 'transition']"
                >
                    <CardContent class="space-y-3 p-5">
                        <div class="flex items-start gap-2 sm:gap-3">
                            <span
                                class="-ml-2 mt-0.5 flex cursor-grab flex-col items-center text-muted-foreground active:cursor-grabbing"
                                title="Zum Sortieren ziehen"
                            >
                                <GripVertical class="size-5" />
                            </span>
                            <span class="mt-1 size-4 shrink-0 rounded-full" :style="{ backgroundColor: room.color }" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="truncate font-medium">{{ room.name }}</h3>
                                    <Badge v-if="room.club" variant="outline"
                                        ><Landmark class="size-3" /> {{ room.club.short_name || room.club.name }}</Badge
                                    >
                                    <Badge v-else variant="secondary"><Share2 class="size-3" /> gemeinsam genutzt</Badge>
                                    <Badge v-if="!room.is_active" variant="muted">inaktiv</Badge>
                                    <Badge v-if="!room.bookable_by_guests" variant="muted" title="Nicht öffentlich sichtbar, keine Gast-Anfragen"
                                        ><EyeOff class="size-3" /> nicht für Gäste</Badge
                                    >
                                    <Badge
                                        v-if="room.club && !room.bookable_by_other_clubs"
                                        variant="muted"
                                        title="Nur der eigene Verein kann diesen Raum buchen"
                                        ><Lock class="size-3" /> nur {{ room.club.short_name || room.club.name }}</Badge
                                    >
                                </div>
                                <p v-if="room.description" class="line-clamp-2 text-sm text-muted-foreground">{{ room.description }}</p>
                            </div>
                            <div class="flex flex-col">
                                <button
                                    type="button"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-accent disabled:opacity-30"
                                    :disabled="i === 0"
                                    aria-label="Nach vorne"
                                    @click="move(room.id, -1)"
                                >
                                    <ChevronUp class="size-4" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-accent disabled:opacity-30"
                                    :disabled="i === sorted.length - 1"
                                    aria-label="Nach hinten"
                                    @click="move(room.id, 1)"
                                >
                                    <ChevronDown class="size-4" />
                                </button>
                            </div>
                            <Button variant="ghost" size="icon" aria-label="Bearbeiten" @click="edit(room)"><Pencil /></Button>
                            <Button variant="ghost" size="icon" aria-label="Löschen" @click="destroy(room)"><Trash2 /></Button>
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            <span v-if="room.capacity" class="inline-flex items-center gap-1"><Users class="size-4" /> {{ room.capacity }}</span>
                            <span>{{ fmtMoney(room.price_per_hour) }} / Std.</span>
                            <span>{{ fmtMoney(room.price_per_day) }} / Tag</span>
                            <span>{{ room.bookings_count }} Buchungen</span>
                        </div>
                    </CardContent>
                </Card>
            </div>
            <EmptyState v-else :icon="DoorOpen" title="Noch keine Räume" description="Lege den ersten Raum an.">
                <Button class="mt-2" @click="edit(null)"><Plus /> Raum anlegen</Button>
            </EmptyState>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Raum bearbeiten' : 'Neuer Raum' }}</DialogTitle>
                </DialogHeader>
                <form id="room-form" class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input id="name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="club">Zuordnung</Label>
                        <NativeSelect id="club" v-model="form.club_id">
                            <option value="">Gemeinsam genutzt – alle Vereine müssen zustimmen</option>
                            <option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }} – genehmigt dieser Verein</option>
                        </NativeSelect>
                        <InputError :message="form.errors.club_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="description">Beschreibung</Label>
                        <Textarea id="description" v-model="form.description" rows="2" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="capacity">Kapazität (Personen)</Label>
                            <Input id="capacity" v-model.number="form.capacity" type="number" min="1" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pph">Preis pro Stunde (€)</Label>
                            <Input id="pph" v-model="form.price_per_hour" type="number" step="0.01" min="0" />
                            <InputError :message="form.errors.price_per_hour" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="ppd">Preis pro Tag (€)</Label>
                            <Input id="ppd" v-model="form.price_per_day" type="number" step="0.01" min="0" />
                            <InputError :message="form.errors.price_per_day" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label>Farbe im Kalender</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in palette"
                                :key="c"
                                type="button"
                                :aria-label="`Farbe ${c}`"
                                class="size-8 rounded-full ring-offset-2 ring-offset-background transition"
                                :class="form.color === c ? 'ring-2 ring-foreground' : ''"
                                :style="{ backgroundColor: c }"
                                @click="form.color = c"
                            />
                            <input
                                v-model="form.color"
                                type="color"
                                class="size-8 cursor-pointer rounded border bg-transparent"
                                aria-label="Eigene Farbe"
                            />
                        </div>
                    </div>
                    <div class="grid gap-4 rounded-lg border p-4">
                        <div class="flex items-start gap-2 sm:gap-3">
                            <Switch id="room-active" v-model:checked="form.is_active" class="mt-0.5" />
                            <div class="grid gap-1">
                                <Label for="room-active" class="font-normal">Aktiv (buchbar)</Label>
                                <p class="text-xs text-muted-foreground">Inaktive Räume kann niemand buchen. Bestehende Termine bleiben erhalten.</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 transition-opacity" :class="!form.is_active && 'opacity-50'">
                            <Switch id="room-guests" v-model:checked="form.bookable_by_guests" :disabled="!form.is_active" class="mt-0.5" />
                            <div class="grid gap-1">
                                <Label for="room-guests" class="font-normal">Für Gäste buchbar</Label>
                                <p class="text-xs text-muted-foreground">
                                    Ausgeschaltet erscheint der Raum nicht öffentlich: weder in der Raumübersicht noch im Anfrageformular, und die
                                    Raumseite ist nur für angemeldete Mitglieder erreichbar. Termine bleiben im Belegungsplan sichtbar.
                                </p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 transition-opacity" :class="(!form.is_active || form.club_id === '') && 'opacity-50'">
                            <Switch
                                id="room-other-clubs"
                                :checked="form.club_id === '' ? true : form.bookable_by_other_clubs"
                                :disabled="!form.is_active || form.club_id === ''"
                                class="mt-0.5"
                                @update:checked="form.bookable_by_other_clubs = $event"
                            />
                            <div class="grid gap-1">
                                <Label for="room-other-clubs" class="font-normal">Für andere Vereine buchbar</Label>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        form.club_id === ''
                                            ? 'Gemeinsam genutzte Räume können immer alle Vereine buchen.'
                                            : 'Ausgeschaltet können nur Mitglieder des zugeordneten Vereins und Admins diesen Raum buchen.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="open = false">Abbrechen</Button>
                    <Button type="submit" form="room-form" :disabled="form.processing">Speichern</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
