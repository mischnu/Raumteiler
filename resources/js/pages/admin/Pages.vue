<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtRelative } from '@/lib/format';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ChevronRight, DoorOpen, ExternalLink, FileText, Home, Landmark, Plus } from 'lucide-vue-next';
import { ref } from 'vue';

interface PageRow {
    id: number;
    type: string;
    title: string;
    slug: string;
    url: string;
    is_published: boolean;
    show_in_menu: boolean;
    blocks_count: number;
    cover: string | null;
    inactive_room: boolean;
    updated_at: string | null;
}

defineProps<{ groups: { title: string; type: string; pages: PageRow[] }[] }>();

const icons: Record<string, unknown> = { home: Home, room: DoorOpen, club: Landmark, custom: FileText };
const hints: Record<string, string> = {
    home: 'Vorstellung des Heims oberhalb des Belegungsplans.',
    room: 'Wird für jeden Raum automatisch angelegt.',
    club: 'Wird für jeden Verein automatisch angelegt.',
    custom: 'Zum Beispiel Anfahrt oder Hausordnung. Erscheinen im Menü der öffentlichen Seiten.',
};

const createOpen = ref(false);
const form = useForm({ title: '' });
const create = () => form.post(route('admin.pages.store'));
</script>

<template>
    <Head title="Seiten" />
    <AppLayout :breadcrumbs="[{ title: 'Seiten', href: '/admin/seiten' }]">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader title="Seiten" description="Öffentliche Seiten mit Text, Bildern und Galerien gestalten.">
                <Button @click="createOpen = true"><Plus /> Eigene Seite</Button>
            </PageHeader>

            <section v-for="g in groups" :key="g.type" class="space-y-2">
                <div>
                    <h2 class="flex items-center gap-2 font-semibold">
                        <component :is="icons[g.type]" class="size-4 text-muted-foreground" /> {{ g.title }}
                    </h2>
                    <p class="text-sm text-muted-foreground">{{ hints[g.type] }}</p>
                </div>
                <Card v-if="g.pages.length">
                    <ul class="divide-y">
                        <li v-for="p in g.pages" :key="p.id" class="flex items-center gap-3 p-3">
                            <Link :href="route('admin.pages.edit', p.id)" class="flex min-w-0 flex-1 items-center gap-3">
                                <span class="size-12 shrink-0 overflow-hidden rounded-md bg-muted">
                                    <img v-if="p.cover" :src="p.cover" alt="" class="size-full object-cover" />
                                </span>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="truncate font-medium">{{ p.title }}</span>
                                        <Badge v-if="!p.is_published" variant="muted">Entwurf</Badge>
                                        <Badge v-if="p.inactive_room" variant="warning">Raum inaktiv</Badge>
                                        <Badge v-if="p.type === 'custom' && p.show_in_menu && p.is_published" variant="outline">im Menü</Badge>
                                    </span>
                                    <span class="block truncate text-xs text-muted-foreground">
                                        {{ p.blocks_count }} Baustein(e) · geändert {{ fmtRelative(p.updated_at) }}
                                    </span>
                                </span>
                            </Link>
                            <Button variant="ghost" size="icon" as-child aria-label="Seite ansehen">
                                <a :href="p.url" target="_blank"><ExternalLink /></a>
                            </Button>
                            <Link :href="route('admin.pages.edit', p.id)"><ChevronRight class="size-5 text-muted-foreground" /></Link>
                        </li>
                    </ul>
                </Card>
                <p v-else class="text-sm text-muted-foreground">Noch keine Seiten.</p>
            </section>
        </div>

        <Dialog v-model:open="createOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Neue Seite</DialogTitle>
                    <DialogDescription
                        >Die Seite wird als Entwurf angelegt. Danach kannst du Inhalte hinzufügen und sie veröffentlichen.</DialogDescription
                    >
                </DialogHeader>
                <form id="new-page" class="grid gap-2" @submit.prevent="create">
                    <Label for="page-title">Titel</Label>
                    <Input id="page-title" v-model="form.title" required placeholder="z. B. Anfahrt" />
                    <InputError :message="form.errors.title" />
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="createOpen = false">Abbrechen</Button>
                    <Button type="submit" form="new-page" :disabled="form.processing">Anlegen</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
