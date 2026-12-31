<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import RoomPicker from '@/components/RoomPicker.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { fmtMoney, isoDate } from '@/lib/format';
import { http } from '@/lib/http';
import type { Room, SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { LoaderCircle, Send } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const props = defineProps<{
    rooms: Room[];
    formToken: string;
    prefill: { start_date?: string; start_time?: string; end_date?: string; end_time?: string; room?: string };
    privacyUrl: string;
}>();

const page = usePage<SharedData>();

const tomorrow = new Date();
tomorrow.setDate(tomorrow.getDate() + 1);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    organization: '',
    purpose: '',
    attendees: null as number | null,
    is_whole_house: false,
    room_ids: props.prefill.room ? [Number(props.prefill.room)] : ([] as number[]),
    start_date: props.prefill.start_date ?? isoDate(tomorrow),
    start_time: props.prefill.start_time ?? '18:00',
    end_date: props.prefill.end_date ?? props.prefill.start_date ?? isoDate(tomorrow),
    end_time: props.prefill.end_time ?? '22:00',
    message: '',
    privacy: false,
    website: '',
    form_token: props.formToken,
});

const estimate = ref<number | null>(null);

const updateEstimate = useDebounceFn(async () => {
    if (!form.is_whole_house && form.room_ids.length === 0) {
        estimate.value = null;
        return;
    }
    try {
        const res = await http<{ price: number | null }>(route('public.estimate'), {
            body: {
                start: `${form.start_date}T${form.start_time}`,
                end: `${form.end_date}T${form.end_time}`,
                room_ids: form.room_ids,
                whole_house: form.is_whole_house,
            },
        });
        estimate.value = res.price;
    } catch {
        estimate.value = null;
    }
}, 400);

watch(() => [form.room_ids, form.is_whole_house, form.start_date, form.start_time, form.end_date, form.end_time], updateEstimate, {
    deep: true,
    immediate: true,
});

watch(
    () => form.start_date,
    (v, old) => {
        if (form.end_date === old || form.end_date < v) form.end_date = v;
    },
);

const submit = () => form.post(route('public.request.store'), { preserveScroll: true });
</script>

<template>
    <Head title="Buchungsanfrage" />
    <PublicLayout>
        <div class="mx-auto max-w-3xl">
            <div class="mb-6 space-y-1">
                <h1 class="break-words text-3xl font-extrabold tracking-[-0.035em] sm:text-4xl">Buchungsanfrage</h1>
                <p class="text-muted-foreground">Frag unverbindlich einen Termin an – wir melden uns per E-Mail bei dir.</p>
                <p v-if="page.props.demoMode" class="text-sm text-amber-700 dark:text-amber-400">
                    Die App läuft gerade im Demo-Modus: Anfragen sind nur zum Ausprobieren, und du bekommst in der Regel keine E-Mails dazu.
                </p>
            </div>

            <form class="space-y-6" @submit.prevent="submit">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-lg">Wann?</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="start_date">Beginn</Label>
                            <div class="flex gap-2">
                                <Input id="start_date" v-model="form.start_date" type="date" required :min="isoDate(new Date())" />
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
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-lg">Welche Räume?</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <RoomPicker v-model:room-ids="form.room_ids" v-model:whole-house="form.is_whole_house" :rooms="rooms" show-prices />
                        <InputError :message="form.errors.room_ids" />
                        <div v-if="estimate !== null" class="flex items-center justify-between rounded-lg bg-primary/5 px-4 py-3 text-sm">
                            <span>Richtpreis für den gewählten Zeitraum</span>
                            <span class="text-base font-semibold">{{ fmtMoney(estimate) }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-lg">Deine Angaben</CardTitle>
                        <CardDescription>Wir verwenden deine Daten ausschließlich, um diese Anfrage zu bearbeiten.</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="name">Name *</Label>
                            <Input id="name" v-model="form.name" required autocomplete="name" />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="organization">Verein / Organisation</Label>
                            <Input id="organization" v-model="form.organization" autocomplete="organization" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">E-Mail *</Label>
                            <Input id="email" v-model="form.email" type="email" required autocomplete="email" />
                            <InputError :message="form.errors.email" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">Telefon</Label>
                            <Input id="phone" v-model="form.phone" type="tel" autocomplete="tel" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="purpose">Anlass *</Label>
                            <Input id="purpose" v-model="form.purpose" required placeholder="z. B. Geburtstagsfeier" />
                            <InputError :message="form.errors.purpose" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="attendees">Personenzahl</Label>
                            <Input id="attendees" v-model.number="form.attendees" type="number" min="1" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="message">Nachricht</Label>
                            <Textarea id="message" v-model="form.message" rows="4" />
                        </div>

                        <!-- Honeypot: für Menschen unsichtbar -->
                        <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                            <label for="website">Website</label>
                            <input id="website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                        </div>

                        <div class="sm:col-span-2">
                            <Label class="flex items-start gap-3 font-normal leading-relaxed">
                                <Checkbox v-model:checked="form.privacy" class="mt-0.5" />
                                <span>
                                    Ich habe die
                                    <a :href="privacyUrl" target="_blank" class="text-primary underline underline-offset-2">Datenschutzerklärung</a>
                                    gelesen und bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage gespeichert werden. *
                                </span>
                            </Label>
                            <InputError :message="form.errors.privacy || form.errors.form_token || form.errors.website" />
                        </div>
                    </CardContent>
                </Card>

                <div class="flex justify-end">
                    <Button type="submit" size="lg" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="animate-spin" />
                        <Send v-else />
                        Anfrage senden
                    </Button>
                </div>
            </form>
        </div>
    </PublicLayout>
</template>
