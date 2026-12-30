<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { useDragSort } from '@/composables/useDragSort';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ChevronDown, ChevronUp, DoorOpen, GripVertical, Landmark, Pencil, Plus, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import { ref } from 'vue';

const confirm = useConfirm();

interface AdminClub {
    id: number;
    name: string;
    short_name: string | null;
    color: string;
    users_count: number;
    rooms_count: number;
    approvers_count: number;
}

const props = defineProps<{ clubs: AdminClub[] }>();
const {
    items: sorted,
    dragging,
    handlers,
    move,
} = useDragSort(
    () => props.clubs,
    () => route('admin.clubs.reorder'),
);

const palette = ['#0ea5e9', '#e11d48', '#16a34a', '#f59e0b', '#7c3aed', '#db2777', '#0d9488', '#475569'];
const open = ref(false);
const editing = ref<AdminClub | null>(null);
const errors = ref<Record<string, string>>({});
const form = useForm({ name: '', short_name: '', color: palette[0] });

function edit(club: AdminClub | null) {
    editing.value = club;
    form.clearErrors();
    form.defaults({ name: club?.name ?? '', short_name: club?.short_name ?? '', color: club?.color ?? palette[0] });
    form.reset();
    open.value = true;
}

function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('admin.clubs.update', editing.value.id), opts);
    else form.post(route('admin.clubs.store'), opts);
}

async function destroy(club: AdminClub) {
    const ok = await confirm({
        title: `Verein „${club.name}“ löschen?`,
        description: 'Das geht nur, wenn dem Verein keine Benutzer und Räume mehr zugeordnet sind.',
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (!ok) return;
    router.delete(route('admin.clubs.destroy', club.id), { preserveScroll: true, onError: (e) => (errors.value = e) });
}
</script>

<template>
    <Head title="Vereine" />
    <AppLayout :breadcrumbs="[{ title: 'Vereine', href: '/admin/vereine' }]">
        <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <PageHeader
                title="Vereine"
                description="Vereine, die das Vereinsheim nutzen. Räume eines Vereins genehmigt dessen Genehmiger; gemeinsam genutzte Räume brauchen die Zustimmung aller Vereine. Reihenfolge per Ziehen ändern – sie gilt auch auf der Startseite."
            >
                <Button @click="edit(null)"><Plus /> Verein anlegen</Button>
            </PageHeader>

            <InputError :message="errors.club" />

            <div v-if="clubs.length" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Card
                    v-for="(club, i) in sorted"
                    :key="club.id"
                    v-bind="handlers(club.id)"
                    :class="[dragging === club.id ? 'opacity-40 ring-2 ring-primary' : '', 'transition']"
                >
                    <CardContent class="space-y-3 p-5">
                        <div class="flex items-start gap-3">
                            <span
                                class="-ml-2 mt-0.5 flex cursor-grab flex-col items-center text-muted-foreground active:cursor-grabbing"
                                title="Zum Sortieren ziehen"
                            >
                                <GripVertical class="size-5" />
                            </span>
                            <span class="mt-1 size-4 shrink-0 rounded-full" :style="{ backgroundColor: club.color }" />
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate font-medium">{{ club.name }}</h3>
                                <p v-if="club.short_name" class="text-sm text-muted-foreground">Kurzname: {{ club.short_name }}</p>
                            </div>
                            <div class="flex flex-col">
                                <button
                                    type="button"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-accent disabled:opacity-30"
                                    :disabled="i === 0"
                                    aria-label="Nach vorne"
                                    @click="move(club.id, -1)"
                                >
                                    <ChevronUp class="size-4" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-accent disabled:opacity-30"
                                    :disabled="i === sorted.length - 1"
                                    aria-label="Nach hinten"
                                    @click="move(club.id, 1)"
                                >
                                    <ChevronDown class="size-4" />
                                </button>
                            </div>
                            <Button variant="ghost" size="icon" aria-label="Bearbeiten" @click="edit(club)"><Pencil /></Button>
                            <Button variant="ghost" size="icon" aria-label="Löschen" @click="destroy(club)"><Trash2 /></Button>
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            <span class="inline-flex items-center gap-1"><Users class="size-4" /> {{ club.users_count }} Benutzer</span>
                            <span class="inline-flex items-center gap-1"><ShieldCheck class="size-4" /> {{ club.approvers_count }} Genehmiger</span>
                            <span class="inline-flex items-center gap-1"><DoorOpen class="size-4" /> {{ club.rooms_count }} eigene Räume</span>
                        </div>
                        <Badge v-if="club.approvers_count === 0" variant="warning">
                            <AlertTriangle class="size-3" /> Kein Genehmiger – Freigaben übernehmen Admins
                        </Badge>
                    </CardContent>
                </Card>
            </div>
            <EmptyState v-else :icon="Landmark" title="Noch keine Vereine" description="Lege die Vereine an, die das Vereinsheim nutzen.">
                <Button class="mt-2" @click="edit(null)"><Plus /> Verein anlegen</Button>
            </EmptyState>
        </div>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Verein bearbeiten' : 'Neuer Verein' }}</DialogTitle>
                    <DialogDescription>Der Kurzname wird in Kalender und Listen angezeigt.</DialogDescription>
                </DialogHeader>
                <form id="club-form" class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="club-name">Name</Label>
                        <Input id="club-name" v-model="form.name" required placeholder="z. B. TSV Musterstadt e.V." />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="club-short">Kurzname</Label>
                        <Input id="club-short" v-model="form.short_name" placeholder="z. B. TSV" />
                        <InputError :message="form.errors.short_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label>Farbe</Label>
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
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="open = false">Abbrechen</Button>
                    <Button type="submit" form="club-form" :disabled="form.processing">Speichern</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
