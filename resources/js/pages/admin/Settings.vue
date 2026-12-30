<script setup lang="ts">
import DemoDataCard, { type DemoCounts } from '@/components/DemoDataCard.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: Record<string, string | null>;
    holidaySources: Record<string, string>;
    holidayRegions: Record<string, string>;
    demo: DemoCounts | null;
    hasClubs: boolean;
    hasRooms: boolean;
}>();
const s = props.settings;

const form = useForm({
    house_name: s.house_name ?? '',
    contact_email: s.contact_email ?? '',
    notification_email: s.notification_email ?? '',
    address: s.address ?? '',
    imprint: s.imprint ?? '',
    privacy: s.privacy ?? '',
    whole_house_price_per_hour: s.whole_house_price_per_hour ?? '',
    whole_house_price_per_day: s.whole_house_price_per_day ?? '',
    whole_house_color: s.whole_house_color || '#7c3aed',
    holiday_source: s.holiday_source || 'openholidays',
    holiday_region: s.holiday_region || 'DE-BY',
    holiday_school: (s.holiday_school ?? '1') === '1',
    request_retention_days: s.request_retention_days ?? '180',
    max_booking_days_ahead: s.max_booking_days_ahead ?? '730',
});

const palette = ['#7c3aed', '#4f46e5', '#0ea5e9', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#db2777', '#475569'];

const submit = () => form.put(route('admin.settings.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Einstellungen" />
    <AppLayout :breadcrumbs="[{ title: 'Einstellungen', href: '/admin/einstellungen' }]">
        <form class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6" @submit.prevent="submit">
            <PageHeader title="Einstellungen" description="Vereinsdaten, Preise, Rechtstexte und Datenschutz.">
                <Button type="submit" :disabled="form.processing">Speichern</Button>
            </PageHeader>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Vereinsheim</CardTitle>
                    <CardDescription>Die nutzenden Vereine verwaltest du unter „Vereine“.</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="house_name">Name des Vereinsheims</Label>
                        <Input id="house_name" v-model="form.house_name" required />
                        <InputError :message="form.errors.house_name" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="address">Adresse des Vereinsheims</Label>
                        <Input id="address" v-model="form.address" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="contact_email">Öffentliche Kontakt-E-Mail</Label>
                        <Input id="contact_email" v-model="form.contact_email" type="email" />
                        <InputError :message="form.errors.contact_email" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="notification_email">Zusätzliche Benachrichtigungsadresse</Label>
                        <Input
                            id="notification_email"
                            v-model="form.notification_email"
                            type="email"
                            placeholder="erhält neue Anfragen & Freigaben"
                        />
                        <InputError :message="form.errors.notification_email" />
                    </div>
                    <p class="text-sm text-muted-foreground sm:col-span-2">
                        Begrüßungstext, Bilder und Inhalte der Startseite bearbeitest du unter
                        <Link :href="route('admin.pages.index')" class="text-primary hover:underline">Seiten</Link>.
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Ganzes Vereinsheim</CardTitle>
                    <CardDescription
                        >Farbe im Kalender und Preise für die Buchung aller Räume. Preise leer lassen, um die Summe der Einzelraumpreise zu
                        verwenden.</CardDescription
                    >
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label>Farbe im Kalender</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in palette"
                                :key="c"
                                type="button"
                                :aria-label="`Farbe ${c}`"
                                class="size-8 rounded-full ring-offset-2 ring-offset-background transition"
                                :class="form.whole_house_color === c ? 'ring-2 ring-foreground' : ''"
                                :style="{ backgroundColor: c }"
                                @click="form.whole_house_color = c"
                            />
                            <input
                                v-model="form.whole_house_color"
                                type="color"
                                class="size-8 cursor-pointer rounded border bg-transparent"
                                aria-label="Eigene Farbe"
                            />
                            <span
                                class="ml-2 inline-flex items-center gap-2 rounded-md px-2.5 py-1 text-xs font-medium text-white"
                                :style="{ backgroundColor: form.whole_house_color }"
                            >
                                Beispiel: Sommerfest
                            </span>
                        </div>
                        <InputError :message="form.errors.whole_house_color" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="whph">Pro Stunde (€)</Label>
                        <Input id="whph" v-model="form.whole_house_price_per_hour" type="number" step="0.01" min="0" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="whpd">Pro Tag (€)</Label>
                        <Input id="whpd" v-model="form.whole_house_price_per_day" type="number" step="0.01" min="0" />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Feiertage</CardTitle>
                    <CardDescription>
                        Werden im Kalender als Hinweis angezeigt; buchen bleibt möglich. Die Daten lädt der Server und speichert sie zwischen –
                        Besucher nehmen keinen Kontakt zur Quelle auf. Ist eine Online-Quelle nicht erreichbar, rechnet Raumteiler die Feiertage
                        selbst aus.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="holiday_source">Quelle</Label>
                        <NativeSelect id="holiday_source" v-model="form.holiday_source">
                            <option v-for="(label, key) in holidaySources" :key="key" :value="key">{{ label }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.holiday_source" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="holiday_region">Bundesland</Label>
                        <NativeSelect id="holiday_region" v-model="form.holiday_region" :disabled="form.holiday_source === 'off'">
                            <option v-for="(label, key) in holidayRegions" :key="key" :value="key">{{ label }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.holiday_region" />
                    </div>
                    <div
                        class="flex items-start gap-3 transition-opacity sm:col-span-2"
                        :class="form.holiday_source !== 'openholidays' && 'opacity-50'"
                    >
                        <Switch
                            id="holiday_school"
                            v-model:checked="form.holiday_school"
                            :disabled="form.holiday_source !== 'openholidays'"
                            class="mt-0.5"
                        />
                        <div class="grid gap-1">
                            <Label for="holiday_school" class="font-normal">Schulferien anzeigen</Label>
                            <p class="text-xs text-muted-foreground">Nur mit der Quelle „OpenHolidays API“ verfügbar.</p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle class="text-base">Buchungsregeln & Datenschutz</CardTitle></CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="ahead">Max. Tage im Voraus buchbar</Label>
                        <Input id="ahead" v-model="form.max_booking_days_ahead" type="number" min="7" />
                        <InputError :message="form.errors.max_booking_days_ahead" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="retention">Löschfrist für Gastdaten (Tage nach Termin)</Label>
                        <Input id="retention" v-model="form.request_retention_days" type="number" min="7" />
                        <InputError :message="form.errors.request_retention_days" />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Rechtstexte</CardTitle>
                    <CardDescription
                        >Werden auf den öffentlichen Seiten Impressum und Datenschutz angezeigt (reiner Text, Zeilenumbrüche bleiben
                        erhalten).</CardDescription
                    >
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="imprint">Impressum</Label>
                        <Textarea id="imprint" v-model="form.imprint" rows="6" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="privacy">Datenschutzerklärung</Label>
                        <Textarea id="privacy" v-model="form.privacy" rows="10" />
                    </div>
                </CardContent>
            </Card>

            <DemoDataCard :demo="demo" :has-rooms="hasRooms" :has-clubs="hasClubs" />
        </form>
    </AppLayout>
</template>
