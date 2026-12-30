<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useConfirm } from '@/composables/useConfirm';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

export interface DemoCounts {
    bookings: number;
    rooms: number;
    clubs: number;
    users: number;
}

const props = defineProps<{ demo: DemoCounts | null; hasRooms: boolean; hasClubs: boolean }>();

const confirm = useConfirm();
const open = ref(false);
const form = useForm({ rooms: !props.hasRooms, clubs: false, users: false, admins: false, password: '' });
const error = computed(() => (form.errors as Record<string, string>).demo);

// Members and approvers always belong to a club
const usersPossible = computed(() => props.hasClubs || form.clubs);
watch(usersPossible, (possible) => {
    if (!possible) form.users = false;
});

const summary = computed(() => {
    if (!props.demo) return '';
    const { bookings, rooms, clubs, users } = props.demo;
    return [
        `${bookings} ${bookings === 1 ? 'Termin' : 'Termine'}`,
        rooms ? `${rooms} ${rooms === 1 ? 'Raum' : 'Räume'}` : '',
        clubs ? `${clubs} ${clubs === 1 ? 'Verein' : 'Vereine'}` : '',
        users ? `${users} Benutzer` : '',
    ]
        .filter(Boolean)
        .join(', ');
});

function openOptions() {
    form.reset();
    form.clearErrors();
    form.rooms = !props.hasRooms;
    open.value = true;
}

function load() {
    form.post(route('admin.demo.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
}

async function destroy() {
    const ok = await confirm({
        title: 'Alle Demo-Daten löschen?',
        description: `Gelöscht werden: ${summary.value}. Dazu kommen alle Buchungen, die mit Demo-Benutzern angelegt wurden. Deine echten Daten bleiben erhalten, ebenso Demo-Räume und Demo-Vereine, die du schon dafür benutzt.`,
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (ok) form.delete(route('admin.demo.destroy'), { preserveScroll: true });
}
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">Demo-Daten</CardTitle>
            <CardDescription>
                Beispieldaten zum Ausprobieren und Vorführen. Solange sie geladen sind, ist die App im Demo-Modus: Sie zeigt ein „Demo“-Badge und
                verschickt E-Mails nur an registrierte Benutzer und an Adressen der eigenen Domain. Einladungen gehen weiterhin an alle, Gäste
                bekommen in der Regel keine Mails.
            </CardDescription>
        </CardHeader>
        <CardContent class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <Button v-if="demo" type="button" variant="outline" :disabled="form.processing" @click="destroy">Demo-Daten löschen</Button>
            <Button v-else type="button" variant="outline" @click="openOptions">Demo-Daten laden</Button>
            <p v-if="demo" class="text-sm text-muted-foreground">Geladen: {{ summary }}</p>
            <InputError v-if="demo" :message="error" />
        </CardContent>
    </Card>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Demo-Daten laden</DialogTitle>
                <DialogDescription>
                    Bestehende Daten bleiben unverändert. Die Demo-Termine sind auch im öffentlichen Belegungsplan und in den Kalender-Abos zu sehen.
                </DialogDescription>
            </DialogHeader>
            <form id="demo-form" class="grid gap-4" @submit.prevent="load">
                <div class="flex items-start gap-3">
                    <Switch id="demo_bookings" :checked="true" disabled class="mt-0.5" />
                    <div class="grid gap-1">
                        <Label for="demo_bookings" class="font-normal">Termine</Label>
                        <p class="text-xs text-muted-foreground">
                            Regelmäßige und einzelne Termine, offene Freigaben und Gast-Anfragen. Immer dabei.
                        </p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <Switch id="demo_rooms" v-model:checked="form.rooms" class="mt-0.5" />
                    <div class="grid gap-1">
                        <Label for="demo_rooms" class="font-normal">Räume anlegen</Label>
                        <p class="text-xs text-muted-foreground">
                            Legt drei Räume für die Termine an. Ohne sie
                            {{
                                hasRooms
                                    ? 'kommen die Termine in deine vorhandenen Räume, und belegte Zeiten werden ausgelassen.'
                                    : 'gibt es nur Termine für das ganze Vereinsheim.'
                            }}
                        </p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <Switch id="demo_clubs" v-model:checked="form.clubs" class="mt-0.5" />
                    <div class="grid gap-1">
                        <Label for="demo_clubs" class="font-normal">Vereine anlegen</Label>
                        <p class="text-xs text-muted-foreground">
                            Legt zwei Vereine an. Solange es sie gibt, müssen auch sie echten Buchungen in gemeinsam genutzten Räumen und im ganzen
                            Vereinsheim zustimmen. Das kannst du als Admin übernehmen.
                        </p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <Switch id="demo_users" v-model:checked="form.users" :disabled="!usersPossible" class="mt-0.5" />
                    <div class="grid flex-1 gap-1">
                        <Label for="demo_users" class="font-normal">Benutzer anlegen</Label>
                        <p class="text-xs text-muted-foreground">
                            Legt für zwei Vereine je einen Genehmiger und ein Mitglied an, mit Adressen wie gs@raumteiler.test. Sie bekommen keine
                            E-Mails.<template v-if="!hasClubs"> Geht nur zusammen mit den Demo-Vereinen.</template>
                        </p>
                        <InputError :message="form.errors.users" />
                        <div v-if="form.users" class="mt-2 grid gap-4">
                            <div class="grid gap-2 sm:max-w-xs">
                                <Label for="demo_password">Passwort für alle Demo-Benutzer</Label>
                                <Input
                                    id="demo_password"
                                    v-model="form.password"
                                    type="text"
                                    autocomplete="off"
                                    autocapitalize="off"
                                    spellcheck="false"
                                />
                                <InputError :message="form.errors.password" />
                            </div>
                            <div class="flex items-start gap-3">
                                <Switch id="demo_admins" v-model:checked="form.admins" class="mt-0.5" />
                                <div class="grid gap-1">
                                    <Label for="demo_admins" class="font-normal">Auch zwei Admins anlegen</Label>
                                    <p class="text-xs text-amber-700 dark:text-amber-400">
                                        Demo-Admins haben vollen Zugriff, auch auf echte Daten. Gib das Passwort dann nur an Leute weiter, denen du
                                        vertraust.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <InputError :message="error" />
            </form>
            <DialogFooter class="gap-2">
                <Button type="button" variant="outline" @click="open = false">Abbrechen</Button>
                <Button type="submit" form="demo-form" :disabled="form.processing">Demo-Daten laden</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
