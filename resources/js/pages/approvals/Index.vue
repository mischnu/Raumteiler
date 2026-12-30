<script setup lang="ts">
import ApprovalStatus from '@/components/ApprovalStatus.vue';
import BookingDetailDialog from '@/components/BookingDetailDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { approvalInfo } from '@/lib/approval';
import { fmtDate, fmtMoney, fmtPeriod, fmtRelative } from '@/lib/format';
import type { Booking, SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { AlertTriangle, Check, CheckCheck, Globe, Mail, MessageSquare, Phone, Repeat, Users, X } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

interface Group {
    key: string;
    external: boolean;
    booking: Booking;
    count: number;
    last_start: string;
}

const props = defineProps<{
    club: string | null;
    isAdmin: boolean;
    groups: Group[];
}>();

const page = usePage<SharedData>();
const selected = ref<Booking | null>(null);
const open = ref(false);

const members = computed(() => props.groups.filter((g) => !g.external));
const external = computed(() => props.groups.filter((g) => g.external));

/** Pro Eintrag: Haken „Als Admin für alle Vereine freigeben“ */
const asAdmin = reactive<Record<string, boolean>>({});
/** Pro Gast-Anfrage: Nachricht an den Gast und Preis */
const guestForm = reactive<Record<string, { message: string; price: string }>>({});
watch(
    () => props.groups,
    (groups) => {
        for (const g of groups) {
            if (g.external && !guestForm[g.key]) guestForm[g.key] = { message: '', price: g.booking.price ?? '' };
        }
    },
    { immediate: true },
);
const formFor = (g: Group) => guestForm[g.key] ?? { message: '', price: '' };

const info = (g: Group) => {
    const i = approvalInfo(g.booking, page.props.auth.user, asAdmin[g.key] ?? false, page.props.severalClubs);
    const blocked = g.booking.conflicts.length > 0;
    return { ...i, disabled: i.disabled || blocked };
};

function approve(g: Group) {
    const extra = g.external ? { guest_message: formFor(g).message || null, price: formFor(g).price === '' ? null : formFor(g).price } : {};
    router.post(
        route('approvals.approve', g.booking.id),
        { scope: g.count > 1 ? 'following' : 'single', as_admin: info(g).asAdmin, ...extra },
        { preserveScroll: true },
    );
}

function reject(g: Group) {
    const reason = prompt(
        g.external ? 'Begründung für die Absage (wird dem Gast per E-Mail mitgeteilt, optional):' : 'Begründung für die Ablehnung (optional):',
    );
    if (reason === null) return;
    router.post(route('approvals.reject', g.booking.id), { scope: g.count > 1 ? 'following' : 'single', reason }, { preserveScroll: true });
}

const sections = computed(() =>
    [
        { title: 'Von Mitgliedern', description: 'Mitglieder haben Vorrang.', items: members.value, external: false },
        {
            title: 'Extern (Gäste)',
            description:
                'Anfragen über das öffentliche Formular. Sie halten den Zeitraum nicht frei; überschneiden sie sich mit einer Buchung, können sie nur abgelehnt werden.',
            items: external.value,
            external: true,
        },
    ].filter((s) => s.items.length),
);
</script>

<template>
    <Head title="Freigaben" />
    <AppLayout :breadcrumbs="[{ title: 'Freigaben', href: '/freigaben' }]">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader
                title="Freigaben"
                :description="
                    !page.props.severalClubs
                        ? 'Vorgemerkte Belegungen, die noch freigegeben werden müssen.'
                        : isAdmin && club
                          ? `Als Admin mit Verein stimmst du standardmäßig nur für ${club} zu. Mit dem Haken „Als Admin für alle“ gibst du eine Buchung sofort komplett frei.`
                          : club
                            ? `Vorgemerkte Belegungen, die die Zustimmung von ${club} brauchen. Bei gemeinsam genutzten Räumen ist die Buchung bestätigt, sobald alle Vereine zugestimmt haben.`
                            : 'Als Admin kannst du alle vorgemerkten Belegungen direkt freigeben.'
                "
            />

            <InputError :message="page.props.errors?.approve" />

            <section v-for="section in sections" :key="section.title" class="space-y-3">
                <div>
                    <h2 class="flex items-center gap-2 font-semibold">
                        <Globe v-if="section.external" class="size-4 text-amber-600" />
                        {{ section.title }}
                        <Badge variant="muted">{{ section.items.length }}</Badge>
                    </h2>
                    <p class="text-sm text-muted-foreground">{{ section.description }}</p>
                </div>

                <Card v-for="g in section.items" :key="g.key" :class="g.external ? 'border-amber-500/40' : ''">
                    <CardContent class="flex flex-col gap-4 p-4 md:flex-row md:items-start">
                        <span class="hidden h-12 w-1.5 shrink-0 rounded-full md:block" :style="{ backgroundColor: g.booking.color }" />
                        <div class="min-w-0 flex-1 space-y-1">
                            <button class="text-left" @click="((selected = g.booking), (open = true))">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{ g.booking.title }}</span>
                                    <Badge v-if="g.external" variant="warning"><Globe class="size-3" /> Extern</Badge>
                                    <Badge v-if="g.count > 1" variant="secondary"><Repeat class="size-3" /> {{ g.count }} Termine</Badge>
                                </span>
                            </button>
                            <p class="text-sm text-muted-foreground">
                                {{ fmtPeriod(g.booking.start, g.booking.end) }}
                                <template v-if="g.count > 1"> bis {{ fmtDate(g.last_start) }}</template>
                                · {{ g.booking.rooms.join(', ') }}
                            </p>
                            <p v-if="!g.external" class="text-sm text-muted-foreground">
                                von {{ g.booking.creator }}<template v-if="g.booking.creator_club"> ({{ g.booking.creator_club }})</template>
                            </p>

                            <!-- Gast-Details -->
                            <div v-if="g.external && g.booking.guest" class="mt-2 grid gap-1 rounded-md bg-muted/50 p-3 text-sm">
                                <p class="font-medium">
                                    {{ g.booking.guest.name
                                    }}<span v-if="g.booking.guest.organization" class="font-normal text-muted-foreground">
                                        · {{ g.booking.guest.organization }}</span
                                    >
                                </p>
                                <p class="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                                    <a :href="`mailto:${g.booking.guest.email}`" class="inline-flex items-center gap-1 text-primary hover:underline"
                                        ><Mail class="size-3.5" />{{ g.booking.guest.email }}</a
                                    >
                                    <a
                                        v-if="g.booking.guest.phone"
                                        :href="`tel:${g.booking.guest.phone}`"
                                        class="inline-flex items-center gap-1 hover:underline"
                                        ><Phone class="size-3.5" />{{ g.booking.guest.phone }}</a
                                    >
                                    <span v-if="g.booking.guest.attendees" class="inline-flex items-center gap-1"
                                        ><Users class="size-3.5" />{{ g.booking.guest.attendees }} Personen</span
                                    >
                                    <span>Richtpreis {{ fmtMoney(g.booking.guest.price_estimate) }}</span>
                                    <span v-if="g.booking.guest.received_at">eingegangen {{ fmtRelative(g.booking.guest.received_at) }}</span>
                                </p>
                                <p v-if="g.booking.guest.message" class="flex gap-1.5 whitespace-pre-line">
                                    <MessageSquare class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />{{ g.booking.guest.message }}
                                </p>
                            </div>

                            <div
                                v-if="g.booking.conflicts.length"
                                class="mt-2 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400"
                            >
                                <p class="flex items-center gap-2 font-medium"><AlertTriangle class="size-4" /> Zeitraum inzwischen belegt durch:</p>
                                <ul class="mt-1 list-inside list-disc">
                                    <li v-for="c in g.booking.conflicts" :key="c.start + c.title">{{ c.title }} ({{ fmtPeriod(c.start, c.end) }})</li>
                                </ul>
                                <p class="mt-1">Diese Anfrage kann nur noch abgelehnt werden.</p>
                            </div>

                            <ApprovalStatus :approvals="g.booking.approvals" class="mt-2" />

                            <!-- Nachricht und Preis für den Gast -->
                            <details v-if="g.external && !g.booking.conflicts.length && g.booking.can_approve" class="mt-2 text-sm">
                                <summary class="cursor-pointer text-primary">Nachricht an den Gast &amp; Preis</summary>
                                <div class="mt-2 grid gap-3 sm:grid-cols-[1fr_160px]">
                                    <div class="grid gap-1.5">
                                        <Label :for="`msg-${g.key}`" class="text-xs">Nachricht (erscheint in der Bestätigungs-Mail)</Label>
                                        <Textarea
                                            :id="`msg-${g.key}`"
                                            v-model="formFor(g).message"
                                            rows="2"
                                            placeholder="z. B. Schlüsselübergabe am Vortag bei …"
                                        />
                                    </div>
                                    <div class="grid gap-1.5">
                                        <Label :for="`price-${g.key}`" class="text-xs">Preis (€)</Label>
                                        <Input :id="`price-${g.key}`" v-model="formFor(g).price" type="number" step="0.01" min="0" />
                                    </div>
                                </div>
                            </details>
                        </div>

                        <div class="flex flex-col items-stretch gap-2 md:items-end">
                            <div class="flex gap-2">
                                <Button v-if="g.booking.can_reject" variant="outline" size="sm" @click="reject(g)"><X /> Ablehnen</Button>
                                <Button size="sm" :disabled="info(g).disabled" @click="approve(g)">
                                    <Check /> {{ info(g).label }}{{ g.count > 1 ? ` (${g.count} Termine)` : '' }}
                                </Button>
                            </div>
                            <Label
                                v-if="info(g).showToggle && !g.booking.conflicts.length"
                                class="flex items-center gap-2 text-xs font-normal text-muted-foreground"
                            >
                                <Checkbox v-model:checked="asAdmin[g.key]" class="size-4" />
                                Als Admin für alle Vereine freigeben
                            </Label>
                            <p v-if="info(g).forAll && !g.booking.conflicts.length" class="text-xs text-amber-700 dark:text-amber-400 md:text-right">
                                Als Admin für alle Vereine freigeben
                            </p>
                            <p
                                v-if="info(g).hint && !asAdmin[g.key] && !g.booking.conflicts.length"
                                class="text-xs text-muted-foreground md:text-right"
                            >
                                {{ info(g).hint }}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </section>

            <EmptyState v-if="!groups.length" :icon="CheckCheck" title="Alles erledigt" description="Es warten keine Belegungen auf Freigabe." />
        </div>
        <BookingDetailDialog v-model:open="open" :booking="selected" @changed="router.reload()" />
    </AppLayout>
</template>
