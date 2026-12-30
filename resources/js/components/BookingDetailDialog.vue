<script setup lang="ts">
import ApprovalStatus from '@/components/ApprovalStatus.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { approvalInfo } from '@/lib/approval';
import { fmtMoney, fmtPeriod } from '@/lib/format';
import type { Booking, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Ban, Check, Clock, DoorOpen, Eye, Globe, Mail, Pencil, Phone, Repeat, User, Users, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ booking: Booking | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ (e: 'changed'): void }>();

type Action = 'cancel' | 'reject' | null;
const action = ref<Action>(null);
const reason = ref('');
const scope = ref<'single' | 'following'>('single');
const processing = ref(false);

const page = usePage<SharedData>();
/** Admins geben endgültig frei; Genehmiger stimmen für ihren Verein zu. */
const asAdminChecked = ref(false);
const approval = computed(() =>
    props.booking ? approvalInfo(props.booking, page.props.auth.user, asAdminChecked.value, page.props.severalClubs) : null,
);
const error = ref<string | null>(null);

watch(open, (v) => {
    if (!v) {
        action.value = null;
        reason.value = '';
        scope.value = 'single';
        asAdminChecked.value = false;
        error.value = null;
    }
});

function submit(kind: 'approve' | 'reject' | 'cancel') {
    if (!props.booking) return;
    const url = {
        approve: route('approvals.approve', props.booking.id),
        reject: route('approvals.reject', props.booking.id),
        cancel: route('bookings.cancel', props.booking.id),
    }[kind];
    processing.value = true;
    router.post(
        url,
        { scope: scope.value, reason: reason.value || null, as_admin: kind === 'approve' ? (approval.value?.asAdmin ?? false) : false },
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                emit('changed');
            },
            onError: (e) => (error.value = e.approve ?? Object.values(e)[0] ?? null),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent v-if="booking" class="max-h-[90svh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full" :style="{ backgroundColor: booking.color }" />
                    <StatusBadge :status="booking.status" />
                    <Badge v-if="booking.external" variant="warning"><Globe class="size-3" /> Extern</Badge>
                </div>
                <DialogTitle class="text-xl">{{ booking.title }}</DialogTitle>
                <DialogDescription v-if="booking.description" class="whitespace-pre-line">{{ booking.description }}</DialogDescription>
            </DialogHeader>

            <dl class="grid gap-3 text-sm">
                <div class="flex gap-3">
                    <Clock class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>{{ fmtPeriod(booking.start, booking.end) }}</dd>
                </div>
                <div v-if="booking.series_label" class="flex gap-3">
                    <Repeat class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>{{ booking.series_label }}</dd>
                </div>
                <div class="flex gap-3">
                    <DoorOpen class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>{{ booking.rooms.join(', ') }}</dd>
                </div>
                <div class="flex gap-3">
                    <User class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd v-if="booking.external">
                        Gast-Anfrage<template v-if="booking.guest"> von {{ booking.guest.name }}</template>
                        <template v-if="booking.guest?.organization"> ({{ booking.guest.organization }})</template>
                    </dd>
                    <dd v-else>
                        Eingetragen von {{ booking.creator ?? 'unbekannt'
                        }}<template v-if="booking.creator_club"> ({{ booking.creator_club }})</template>
                    </dd>
                </div>
                <div v-if="booking.contact_name" class="flex gap-3">
                    <Users class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>
                        {{ booking.contact_name }}
                        <span v-if="booking.attendees" class="text-muted-foreground"> · {{ booking.attendees }} Personen</span>
                    </dd>
                </div>
                <div v-if="booking.contact_email" class="flex gap-3">
                    <Mail class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>
                        <a :href="`mailto:${booking.contact_email}`" class="text-primary hover:underline">{{ booking.contact_email }}</a>
                    </dd>
                </div>
                <div v-if="booking.contact_phone" class="flex gap-3">
                    <Phone class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>
                        <a :href="`tel:${booking.contact_phone}`" class="text-primary hover:underline">{{ booking.contact_phone }}</a>
                    </dd>
                </div>
                <div class="flex gap-3">
                    <Eye class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <dd>{{ booking.is_title_public ? 'Titel öffentlich sichtbar' : 'Öffentlich nur als „Belegt“ sichtbar' }}</dd>
                </div>
                <div v-if="booking.status === 'pending' && booking.approvals.length" class="space-y-1.5 rounded-md border px-3 py-2">
                    <p class="text-xs font-medium text-muted-foreground">Zustimmung der Vereine</p>
                    <ApprovalStatus :approvals="booking.approvals" />
                </div>
                <div v-if="booking.guest?.message" class="whitespace-pre-line rounded-md bg-muted px-3 py-2">
                    <span class="font-medium">Nachricht des Gastes:</span> {{ booking.guest.message }}
                </div>
                <div
                    v-if="booking.conflicts.length"
                    class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 text-red-700 dark:text-red-400"
                >
                    Zeitraum inzwischen belegt durch {{ booking.conflicts.map((c) => c.title).join(', ') }} – diese Anfrage kann nur noch abgelehnt
                    werden.
                </div>
                <div v-if="booking.price" class="rounded-md bg-muted px-3 py-2">Preis: {{ fmtMoney(booking.price) }}</div>
                <div v-if="booking.internal_note" class="whitespace-pre-line rounded-md bg-muted px-3 py-2">
                    <span class="font-medium">Interne Notiz:</span> {{ booking.internal_note }}
                </div>
                <div v-if="booking.status_reason" class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
                    Begründung: {{ booking.status_reason }}
                </div>
            </dl>

            <div v-if="action" class="space-y-3 rounded-lg border p-3">
                <div v-if="booking.series_id" class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="scope" type="radio" value="single" /> Nur dieser Termin</label>
                    <label class="flex items-center gap-2"><input v-model="scope" type="radio" value="following" /> Dieser und alle folgenden</label>
                </div>
                <div class="grid gap-2">
                    <Label for="reason">Begründung (optional, wird per E-Mail mitgeteilt)</Label>
                    <Textarea id="reason" v-model="reason" rows="2" />
                </div>
                <div class="flex justify-end gap-2">
                    <Button variant="ghost" size="sm" @click="action = null">Zurück</Button>
                    <Button variant="destructive" size="sm" :disabled="processing" @click="submit(action)">
                        {{ action === 'cancel' ? 'Stornieren' : 'Ablehnen' }}
                    </Button>
                </div>
            </div>

            <template v-else>
                <Label
                    v-if="booking.can_approve && approval?.showToggle"
                    class="flex items-start gap-2 rounded-md border border-dashed px-3 py-2 text-sm font-normal"
                >
                    <Checkbox v-model:checked="asAdminChecked" class="mt-0.5" />
                    <span>
                        Als Admin für alle Vereine freigeben
                        <span class="block text-xs text-muted-foreground">
                            {{
                                approval.hint
                                    ? `${approval.hint} Freigeben ist nur als Admin für alle möglich.`
                                    : `Ohne Haken stimmst du nur für ${page.props.auth.user?.club} zu.`
                            }}
                        </span>
                    </span>
                </Label>
                <p v-if="booking.can_approve && approval?.forAll" class="text-xs text-amber-700 dark:text-amber-400 sm:text-right">
                    Als Admin für alle Vereine freigeben
                </p>
                <p v-if="error" class="text-sm text-red-600 dark:text-red-500">{{ error }}</p>
                <DialogFooter class="flex-col gap-2 sm:flex-row sm:justify-between">
                    <div class="flex gap-2">
                        <Button v-if="booking.can_edit" variant="outline" size="sm" as-child>
                            <Link :href="route('bookings.edit', booking.id)"><Pencil /> Bearbeiten</Link>
                        </Button>
                        <Button
                            v-if="booking.can_edit && ['pending', 'confirmed'].includes(booking.status)"
                            variant="outline"
                            size="sm"
                            @click="action = 'cancel'"
                        >
                            <Ban /> Stornieren
                        </Button>
                    </div>
                    <div v-if="booking.can_approve || booking.can_reject" class="flex gap-2">
                        <div v-if="booking.series_id" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <label class="flex items-center gap-1"><input v-model="scope" type="radio" value="single" /> einzeln</label>
                            <label class="flex items-center gap-1"><input v-model="scope" type="radio" value="following" /> + folgende</label>
                        </div>
                        <Button v-if="booking.can_reject" variant="outline" size="sm" @click="action = 'reject'"><X /> Ablehnen</Button>
                        <Button
                            v-if="booking.can_approve"
                            size="sm"
                            :disabled="processing || approval?.disabled || booking.conflicts.length > 0"
                            @click="submit('approve')"
                        >
                            <Check /> {{ approval?.label }}
                        </Button>
                    </div>
                </DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
