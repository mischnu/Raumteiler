<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDateTime, fmtRelative } from '@/lib/format';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, KeyRound, Landmark, Link2, Mail, Pencil, RefreshCw, ShieldCheck, Trash2, UserPlus, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const confirm = useConfirm();

type Role = 'admin' | 'approver' | 'member';

interface AdminUser {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: Role;
    club_id: number | null;
    club: string | null;
    is_active: boolean;
    last_login_at: string | null;
    passkeys_count: number;
    social_accounts_count: number;
}

const props = defineProps<{
    users: AdminUser[];
    invitations: {
        id: number;
        name: string;
        email: string;
        role: Role;
        club: string | null;
        expires_at: string;
        expired: boolean;
        inviter: string | null;
    }[];
    clubs: { id: number; name: string; short_name: string | null }[];
}>();

const roleLabels: Record<Role, string> = { admin: 'Admin', approver: 'Genehmiger', member: 'Mitglied' };
const roleHints: Record<Role, string> = {
    member: 'Buchen, Belegungsplan, Anfragen bearbeiten',
    approver: 'Zusätzlich: Buchungen des eigenen Vereins genehmigen, bearbeiten und stornieren',
    admin: 'Alle Rechte inkl. Benutzer, Vereine, Räume und Einstellungen',
};

const page = usePage<SharedData>();
const me = page.props.auth.user?.id;
const errors = ref<Record<string, string>>({});
const clubFilter = ref<string>('');

const filtered = computed(() =>
    props.users.filter((u) => clubFilter.value === '' || (clubFilter.value === 'none' ? u.club_id === null : String(u.club_id) === clubFilter.value)),
);

// ---------- Einladen ----------
const inviteOpen = ref(false);
const invite = useForm({ name: '', email: '', role: 'member' as Role, club_id: '' as number | '' });

function sendInvite() {
    invite
        .transform((d) => ({ ...d, club_id: d.club_id === '' ? null : d.club_id }))
        .post(route('admin.users.invite'), {
            preserveScroll: true,
            onSuccess: () => {
                inviteOpen.value = false;
                invite.reset();
            },
        });
}

// ---------- Bearbeiten ----------
const editOpen = ref(false);
const editing = ref<AdminUser | null>(null);
const edit = useForm({ role: 'member' as Role, club_id: '' as number | '', is_active: true as boolean });

function openEdit(u: AdminUser) {
    editing.value = u;
    edit.clearErrors();
    edit.defaults({ role: u.role, club_id: u.club_id ?? '', is_active: u.is_active });
    edit.reset();
    editOpen.value = true;
}

function saveEdit() {
    if (!editing.value) return;
    edit.transform((d) => ({ ...d, club_id: d.club_id === '' ? null : d.club_id })).put(route('admin.users.update', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => (editOpen.value = false),
    });
}

function toggleActive(u: AdminUser) {
    router.put(
        route('admin.users.update', u.id),
        { role: u.role, club_id: u.club_id, is_active: !u.is_active },
        { preserveScroll: true, onError: (e) => (errors.value = e) },
    );
}

async function destroy(u: AdminUser) {
    const ok = await confirm({
        title: `${u.name} löschen?`,
        description: 'Das Konto wird gelöscht, die Buchungen bleiben erhalten.',
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (ok) {
        router.delete(route('admin.users.destroy', u.id), { preserveScroll: true, onError: (e) => (errors.value = e) });
    }
}
</script>

<template>
    <Head title="Benutzer" />
    <AppLayout :breadcrumbs="[{ title: 'Benutzer', href: '/admin/benutzer' }]">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader title="Benutzer" description="Mitglieder einladen, Vereine zuordnen, Rollen vergeben und Zugänge sperren.">
                <NativeSelect v-model="clubFilter" class="w-48" aria-label="Nach Verein filtern">
                    <option value="">Alle Vereine</option>
                    <option v-for="c in clubs" :key="c.id" :value="String(c.id)">{{ c.short_name || c.name }}</option>
                    <option value="none">Ohne Verein</option>
                </NativeSelect>
                <Button @click="inviteOpen = true"><UserPlus /> Einladen</Button>
            </PageHeader>

            <InputError :message="errors.user || errors.club_id" />

            <Card v-if="invitations.length">
                <CardHeader><CardTitle class="text-base">Offene Einladungen</CardTitle></CardHeader>
                <CardContent class="p-0">
                    <ul class="divide-y">
                        <li v-for="i in invitations" :key="i.id" class="flex flex-wrap items-center gap-3 px-6 py-3">
                            <Mail class="size-4 text-muted-foreground" />
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ i.name }} <span class="font-normal text-muted-foreground">· {{ i.email }}</span>
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ roleLabels[i.role] }}<template v-if="i.club"> · {{ i.club }}</template> ·
                                    {{ i.expired ? 'abgelaufen' : `gültig bis ${fmtDateTime(i.expires_at)}` }}
                                    <template v-if="i.inviter"> · eingeladen von {{ i.inviter }}</template>
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="router.post(route('admin.invitations.resend', i.id), {}, { preserveScroll: true })"
                            >
                                <RefreshCw /> Erneut senden
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Einladung zurückziehen"
                                @click="router.delete(route('admin.invitations.destroy', i.id), { preserveScroll: true })"
                            >
                                <X />
                            </Button>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-0">
                    <ul class="divide-y">
                        <li v-for="u in filtered" :key="u.id" class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:px-6">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{ u.name }}</span>
                                    <Badge v-if="u.role === 'admin'"><ShieldCheck class="size-3" /> Admin</Badge>
                                    <Badge v-else-if="u.role === 'approver'" variant="success"><BadgeCheck class="size-3" /> Genehmiger</Badge>
                                    <Badge v-if="u.club" variant="outline"><Landmark class="size-3" /> {{ u.club }}</Badge>
                                    <Badge v-else-if="u.role !== 'admin'" variant="warning">kein Verein</Badge>
                                    <Badge v-if="!u.is_active" variant="danger">gesperrt</Badge>
                                    <Badge v-if="u.id === me" variant="muted">du</Badge>
                                </div>
                                <p class="truncate text-sm text-muted-foreground">{{ u.email }}</p>
                                <p class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                    <span>Letzte Anmeldung: {{ fmtRelative(u.last_login_at) }}</span>
                                    <span v-if="u.passkeys_count" class="inline-flex items-center gap-1"
                                        ><KeyRound class="size-3" /> {{ u.passkeys_count }} Passkey(s)</span
                                    >
                                    <span v-if="u.social_accounts_count" class="inline-flex items-center gap-1"
                                        ><Link2 class="size-3" /> {{ u.social_accounts_count }} verknüpft</span
                                    >
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button variant="outline" size="sm" @click="openEdit(u)"><Pencil /> Bearbeiten</Button>
                                <Button variant="outline" size="sm" :disabled="u.id === me" @click="toggleActive(u)">
                                    {{ u.is_active ? 'Sperren' : 'Entsperren' }}
                                </Button>
                                <Button variant="ghost" size="icon" aria-label="Löschen" :disabled="u.id === me" @click="destroy(u)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <!-- Einladen -->
        <Dialog v-model:open="inviteOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Person einladen</DialogTitle>
                    <DialogDescription>Die Person erhält eine E-Mail mit einem Link (7 Tage gültig), um ihr Passwort festzulegen.</DialogDescription>
                </DialogHeader>
                <form id="invite-form" class="grid gap-4" @submit.prevent="sendInvite">
                    <div class="grid gap-2">
                        <Label for="inv-name">Name</Label>
                        <Input id="inv-name" v-model="invite.name" required />
                        <InputError :message="invite.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="inv-email">E-Mail-Adresse</Label>
                        <Input id="inv-email" v-model="invite.email" type="email" required />
                        <InputError :message="invite.errors.email" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="inv-role">Rolle</Label>
                        <NativeSelect id="inv-role" v-model="invite.role">
                            <option v-for="(label, value) in roleLabels" :key="value" :value="value">{{ label }}</option>
                        </NativeSelect>
                        <p class="text-xs text-muted-foreground">{{ roleHints[invite.role] }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="inv-club">Verein{{ invite.role === 'admin' ? ' (optional)' : '' }}</Label>
                        <NativeSelect id="inv-club" v-model="invite.club_id">
                            <option value="">{{ invite.role === 'admin' ? 'Kein Verein' : 'Bitte wählen …' }}</option>
                            <option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </NativeSelect>
                        <InputError :message="invite.errors.club_id" />
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="inviteOpen = false">Abbrechen</Button>
                    <Button type="submit" form="invite-form" :disabled="invite.processing"><Mail /> Einladung senden</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Bearbeiten -->
        <Dialog v-model:open="editOpen">
            <DialogContent v-if="editing">
                <DialogHeader>
                    <DialogTitle>{{ editing.name }}</DialogTitle>
                    <DialogDescription>{{ editing.email }}</DialogDescription>
                </DialogHeader>
                <form id="edit-form" class="grid gap-4" @submit.prevent="saveEdit">
                    <div class="grid gap-2">
                        <Label for="edit-role">Rolle</Label>
                        <NativeSelect id="edit-role" v-model="edit.role" :disabled="editing.id === me">
                            <option v-for="(label, value) in roleLabels" :key="value" :value="value">{{ label }}</option>
                        </NativeSelect>
                        <p class="text-xs text-muted-foreground">{{ roleHints[edit.role] }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-club">Verein{{ edit.role === 'admin' ? ' (optional)' : '' }}</Label>
                        <NativeSelect id="edit-club" v-model="edit.club_id">
                            <option value="">{{ edit.role === 'admin' ? 'Kein Verein' : 'Bitte wählen …' }}</option>
                            <option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </NativeSelect>
                        <InputError :message="edit.errors.club_id" />
                    </div>
                    <Label class="flex items-center gap-2 font-normal">
                        <Checkbox v-model:checked="edit.is_active" :disabled="editing.id === me" /> Zugang aktiv
                    </Label>
                    <InputError :message="(edit.errors as Record<string, string>).user" />
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="editOpen = false">Abbrechen</Button>
                    <Button type="submit" form="edit-form" :disabled="edit.processing">Speichern</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
