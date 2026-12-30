<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import RecurrenceEditor, { type Recurrence } from '@/components/RecurrenceEditor.vue';
import RoomPicker from '@/components/RoomPicker.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDate, fmtPeriod, fmtTime, isoDate } from '@/lib/format';
import { http } from '@/lib/http';
import type { Booking, Room, SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { AlertTriangle, CheckCircle2, LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

type EditBooking = Booking & { start_date: string; start_time: string; end_date: string; end_time: string };

const props = defineProps<{
    rooms: Room[];
    booking: EditBooking | null;
    prefill: { start_date?: string; start_time?: string; end_date?: string; end_time?: string; room?: string };
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user?.is_admin ?? false);
const club = computed(() => page.props.auth.user?.club ?? null);
const canApprove = computed(() => page.props.auth.user?.can_approve ?? false);
const severalClubs = computed(() => page.props.severalClubs);
const editing = computed(() => props.booking !== null);
const b = props.booking;
const today = isoDate(new Date());

const form = useForm({
    title: b?.title ?? '',
    description: b?.description ?? '',
    is_title_public: b?.is_title_public ?? false,
    is_whole_house: b?.whole_house ?? false,
    room_ids: b?.room_ids ?? (props.prefill.room ? [Number(props.prefill.room)] : ([] as number[])),
    start_date: b?.start_date ?? props.prefill.start_date ?? today,
    start_time: b?.start_time ?? props.prefill.start_time ?? '18:00',
    end_date: b?.end_date ?? props.prefill.end_date ?? props.prefill.start_date ?? today,
    end_time: b?.end_time ?? props.prefill.end_time ?? '20:00',
    recurrence: {
        frequency: 'none',
        interval: 1,
        weekdays: [],
        monthly_mode: 'day_of_month',
        end_mode: 'until',
        ends_on: '',
        occurrences: 10,
    } as Recurrence,
    contact_name: b?.contact_name ?? '',
    contact_email: b?.contact_email ?? '',
    contact_phone: b?.contact_phone ?? '',
    attendees: b?.attendees ?? (null as number | null),
    price: b?.price ?? '',
    internal_note: b?.internal_note ?? '',
    skip_conflicts: false,
    // Admin mit Verein: nur mit Haken sofort für alle Vereine bestätigt
    as_admin: false,
    apply_to_series: false,
});

const showContact = ref(!!(b?.contact_name || b?.contact_email));

watch(
    () => form.start_date,
    (v, old) => {
        if (form.end_date === old || form.end_date < v) form.end_date = v;
    },
);

// ---------- Konfliktvorschau ----------
interface Slot {
    starts_at: string;
    ends_at: string;
    conflicts: { id: number; title: string; starts_at: string; ends_at: string }[];
}
const slots = ref<Slot[] | null>(null);
const checking = ref(false);
const conflicts = computed(() => (slots.value ?? []).filter((s) => s.conflicts.length));

const payload = () => {
    const data: Record<string, unknown> = { ...form.data() };
    if (!isAdmin.value) delete data.price;
    if (editing.value) data.recurrence = null;
    return data;
};

const check = useDebounceFn(async () => {
    if (!form.is_whole_house && form.room_ids.length === 0) {
        slots.value = null;
        return;
    }
    checking.value = true;
    try {
        const res = await http<{ slots: Slot[] }>(route('bookings.preview'), { body: { ...payload(), ignore_id: props.booking?.id } });
        slots.value = res.slots;
    } catch {
        slots.value = null;
    } finally {
        checking.value = false;
    }
}, 500);

watch(() => [form.room_ids, form.is_whole_house, form.start_date, form.start_time, form.end_date, form.end_time, form.recurrence], check, {
    deep: true,
    immediate: true,
});

const headerHint = computed(() => {
    if (editing.value) {
        return isAdmin.value
            ? 'Als Admin bleiben Änderungen ohne erneute Freigabe gültig.'
            : severalClubs.value
              ? 'Ändern sich Zeit oder Räume, müssen die Vereine erneut zustimmen.'
              : 'Ändern sich Zeit oder Räume, muss die Buchung erneut freigegeben werden.';
    }
    if (!severalClubs.value) {
        return canApprove.value ? 'Die Buchung wird sofort bestätigt.' : 'Deine Buchung wird vorgemerkt und muss noch freigegeben werden.';
    }
    if (isAdmin.value && (!club.value || form.as_admin)) return 'Die Buchung wird sofort für alle Vereine bestätigt.';
    if (club.value && canApprove.value) {
        return `Die Buchung gilt für ${club.value} als freigegeben. Betrifft sie Räume anderer Vereine oder gemeinsam genutzte Räume, müssen die übrigen Vereine noch zustimmen.`;
    }
    return 'Deine Buchung wird vorgemerkt und von den zuständigen Vereinen freigegeben.';
});

const submit = () => {
    form.transform(() => payload());
    if (editing.value) {
        form.put(route('bookings.update', props.booking!.id), { preserveScroll: true });
    } else {
        form.post(route('bookings.store'), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="editing ? 'Buchung bearbeiten' : 'Neue Buchung'" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Belegungsplan', href: '/belegungsplan' },
            { title: editing ? 'Bearbeiten' : 'Neue Buchung', href: '#' },
        ]"
    >
        <div class="mx-auto w-full max-w-4xl p-4 md:p-6">
            <PageHeader :title="editing ? 'Buchung bearbeiten' : 'Neue Buchung'" :description="headerHint" />

            <form class="mt-6 grid gap-6 lg:grid-cols-[1fr_320px]" @submit.prevent="submit">
                <div class="space-y-6">
                    <Card>
                        <CardHeader><CardTitle class="text-lg">Worum geht es?</CardTitle></CardHeader>
                        <CardContent class="grid gap-4">
                            <div class="grid gap-2">
                                <Label for="title">Titel *</Label>
                                <Input id="title" v-model="form.title" required placeholder="z. B. Chorprobe, Jahreshauptversammlung" />
                                <InputError :message="form.errors.title" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="description">Beschreibung</Label>
                                <Textarea id="description" v-model="form.description" rows="3" />
                            </div>
                            <Label class="flex items-start gap-3 font-normal">
                                <Checkbox v-model:checked="form.is_title_public" class="mt-0.5" />
                                <span>
                                    Titel öffentlich anzeigen
                                    <span class="block text-xs text-muted-foreground"
                                        >Sonst sehen Gäste nur „Belegt“. Namen werden nie öffentlich angezeigt.</span
                                    >
                                </span>
                            </Label>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle class="text-lg">Wann?</CardTitle></CardHeader>
                        <CardContent class="grid gap-4">
                            <div class="grid gap-4 2xl:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="start_date">Beginn</Label>
                                    <div class="flex gap-2">
                                        <Input id="start_date" v-model="form.start_date" type="date" required />
                                        <Input v-model="form.start_time" type="time" step="900" required class="w-32" aria-label="Startzeit" />
                                    </div>
                                    <InputError :message="form.errors.start_date || form.errors.start_time" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="end_date">Ende</Label>
                                    <div class="flex gap-2">
                                        <Input id="end_date" v-model="form.end_date" type="date" required :min="form.start_date" />
                                        <Input v-model="form.end_time" type="time" step="900" required class="w-32" aria-label="Endzeit" />
                                    </div>
                                    <InputError :message="form.errors.end_date || form.errors.end_time" />
                                </div>
                            </div>

                            <RecurrenceEditor v-if="!editing" v-model="form.recurrence" :start-date="form.start_date" :errors="form.errors" />

                            <div v-if="editing && booking?.series_id" class="rounded-lg border bg-muted/40 p-3">
                                <p class="text-sm">Dieser Termin gehört zu einer Serie: {{ booking.series_label }}</p>
                                <Label class="mt-2 flex items-center gap-2 font-normal">
                                    <Checkbox v-model:checked="form.apply_to_series" />
                                    Änderungen auf diesen und alle folgenden Termine anwenden (Uhrzeit, Räume, Texte)
                                </Label>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle class="text-lg">Welche Räume?</CardTitle></CardHeader>
                        <CardContent class="space-y-2">
                            <RoomPicker v-model:room-ids="form.room_ids" v-model:whole-house="form.is_whole_house" :rooms="rooms" />
                            <InputError :message="form.errors.room_ids" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="text-lg">Weitere Angaben</CardTitle>
                            <CardDescription>Optional, z. B. wenn ihr für eine externe Person bucht.</CardDescription>
                        </CardHeader>
                        <CardContent class="grid gap-4">
                            <Label class="flex items-center gap-2 font-normal">
                                <Checkbox v-model:checked="showContact" /> Externe Kontaktperson angeben
                            </Label>
                            <div v-if="showContact" class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="contact_name">Name</Label>
                                    <Input id="contact_name" v-model="form.contact_name" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="contact_email">E-Mail</Label>
                                    <Input id="contact_email" v-model="form.contact_email" type="email" />
                                    <InputError :message="form.errors.contact_email" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="contact_phone">Telefon</Label>
                                    <Input id="contact_phone" v-model="form.contact_phone" type="tel" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="attendees">Personenzahl</Label>
                                    <Input id="attendees" v-model.number="form.attendees" type="number" min="1" />
                                </div>
                            </div>
                            <div v-if="isAdmin" class="grid gap-2 sm:max-w-xs">
                                <Label for="price">Preis (€)</Label>
                                <Input
                                    id="price"
                                    v-model="form.price"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    placeholder="leer = automatisch / kein Preis"
                                />
                                <InputError :message="form.errors.price" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="internal_note">Interne Notiz</Label>
                                <Textarea id="internal_note" v-model="form.internal_note" rows="2" placeholder="Nur für Mitglieder sichtbar" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Seitenleiste: Verfügbarkeit -->
                <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base">
                                Verfügbarkeit
                                <LoaderCircle v-if="checking" class="size-4 animate-spin text-muted-foreground" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-3 text-sm">
                            <p v-if="slots === null" class="text-muted-foreground">Wähle Zeitraum und Räume, um die Verfügbarkeit zu prüfen.</p>
                            <template v-else>
                                <div v-if="!conflicts.length" class="flex items-start gap-2 text-emerald-700 dark:text-emerald-400">
                                    <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ slots.length > 1 ? `Alle ${slots.length} Termine sind frei.` : 'Der Zeitraum ist frei.' }}</span>
                                </div>
                                <div v-else class="space-y-2">
                                    <div class="flex items-start gap-2 text-amber-700 dark:text-amber-400">
                                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                                        <span>{{ conflicts.length }} von {{ slots.length }} Termin(en) kollidieren:</span>
                                    </div>
                                    <ul class="max-h-48 space-y-1 overflow-y-auto text-xs">
                                        <li v-for="c in conflicts" :key="c.starts_at" class="rounded bg-amber-500/10 px-2 py-1">
                                            {{ fmtDate(c.starts_at) }} {{ fmtTime(c.starts_at) }} – {{ c.conflicts.map((x) => x.title).join(', ') }}
                                        </li>
                                    </ul>
                                    <Label
                                        v-if="slots.length > 1 && conflicts.length < slots.length"
                                        class="flex items-start gap-2 text-xs font-normal"
                                    >
                                        <Checkbox v-model:checked="form.skip_conflicts" class="mt-0.5 size-4" />
                                        Kollidierende Termine überspringen und nur freie anlegen
                                    </Label>
                                </div>
                                <details v-if="slots.length > 1" class="text-xs text-muted-foreground">
                                    <summary class="cursor-pointer">Alle {{ slots.length }} Termine anzeigen</summary>
                                    <ul class="mt-2 max-h-48 space-y-0.5 overflow-y-auto">
                                        <li v-for="s in slots" :key="s.starts_at" :class="s.conflicts.length ? 'text-amber-600 line-through' : ''">
                                            {{ fmtPeriod(s.starts_at, s.ends_at) }}
                                        </li>
                                    </ul>
                                </details>
                            </template>
                            <InputError :message="(form.errors as Record<string, string>).conflicts" />
                        </CardContent>
                    </Card>

                    <Label
                        v-if="!editing && isAdmin && club && severalClubs"
                        class="flex items-start gap-2 rounded-md border border-dashed px-3 py-2 text-sm font-normal"
                    >
                        <Checkbox v-model:checked="form.as_admin" class="mt-0.5" />
                        <span>
                            Als Admin für alle Vereine freigeben
                            <span class="block text-xs text-muted-foreground">Ohne Haken gilt die Buchung nur für {{ club }} als freigegeben.</span>
                        </span>
                    </Label>

                    <div class="flex gap-2">
                        <Button variant="outline" class="flex-1" as-child>
                            <Link :href="route('calendar')">Abbrechen</Link>
                        </Button>
                        <Button type="submit" class="flex-1" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            Speichern
                        </Button>
                    </div>
                </aside>
            </form>
        </div>
    </AppLayout>
</template>
