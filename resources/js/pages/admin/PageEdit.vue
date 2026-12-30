<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import MediaPicker from '@/components/MediaPicker.vue';
import PageBlockEditor, { type EditorBlock } from '@/components/PageBlockEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MediaItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, ImagePlus, Trash2, X } from 'lucide-vue-next';
import { reactive, ref } from 'vue';

const confirm = useConfirm();

type StoredBlock =
    | { type: 'text'; text?: string }
    | { type: 'image'; media_id?: number; caption?: string | null }
    | { type: 'gallery'; media_ids?: number[]; caption?: string | null };

const props = defineProps<{
    page: {
        id: number;
        type: 'home' | 'room' | 'club' | 'custom';
        title: string;
        slug: string;
        intro: string | null;
        blocks: StoredBlock[];
        cover_media_id: number | null;
        is_published: boolean;
        show_in_menu: boolean;
        sort_order: number;
        url: string;
        context: string | null;
    };
    media: MediaItem[];
}>();

const uid = () => Math.random().toString(36).slice(2, 10);
const toEditor = (b: StoredBlock): EditorBlock =>
    b.type === 'text'
        ? { uid: uid(), type: 'text', text: b.text ?? '' }
        : b.type === 'image'
          ? { uid: uid(), type: 'image', media_id: b.media_id ?? null, caption: b.caption ?? null }
          : { uid: uid(), type: 'gallery', media_ids: b.media_ids ?? [], caption: b.caption ?? null };

// Bekannte Bilder für Vorschauen im Editor
const media = reactive<Record<number, MediaItem>>(Object.fromEntries(props.media.map((m) => [m.id, m])));
const remember = (items: MediaItem[]) => items.forEach((m) => (media[m.id] = m));

const blocks = ref<EditorBlock[]>(props.page.blocks.map(toEditor));

const form = useForm({
    title: props.page.title,
    slug: props.page.slug,
    intro: props.page.intro ?? '',
    cover_media_id: props.page.cover_media_id,
    is_published: props.page.is_published as boolean,
    show_in_menu: props.page.show_in_menu as boolean,
    sort_order: props.page.sort_order,
});

const coverOpen = ref(false);

const typeLabel = { home: 'Startseite', room: 'Raumseite', club: 'Vereinsseite', custom: 'Eigene Seite' }[props.page.type];

function save() {
    form.transform((d) => ({
        ...d,
        // uid ist nur für den Editor
        blocks: blocks.value.map(({ uid: _uid, ...b }) => b), // eslint-disable-line @typescript-eslint/no-unused-vars
    })).put(route('admin.pages.update', props.page.id), { preserveScroll: true });
}

async function destroy() {
    const ok = await confirm({
        title: `Seite „${props.page.title}“ löschen?`,
        description: 'Die Seite wird endgültig gelöscht. Die verwendeten Bilder bleiben in der Mediathek.',
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (ok) router.delete(route('admin.pages.destroy', props.page.id));
}
</script>

<template>
    <Head :title="`Seite: ${page.title}`" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Seiten', href: '/admin/seiten' },
            { title: page.title, href: '#' },
        ]"
    >
        <form class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:p-6 lg:grid-cols-[1fr_300px]" @submit.prevent="save">
            <div class="space-y-6">
                <PageHeader :title="page.title" :description="`${typeLabel}${page.context ? ' · ' + page.context : ''}`" />

                <Card>
                    <CardContent class="grid gap-4 p-6">
                        <div class="grid gap-2">
                            <Label for="title">Titel</Label>
                            <Input id="title" v-model="form.title" required />
                            <InputError :message="form.errors.title" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="intro">Einleitung</Label>
                            <Textarea id="intro" v-model="form.intro" rows="3" placeholder="Kurzer Text unter dem Titel" />
                            <InputError :message="form.errors.intro" />
                        </div>
                    </CardContent>
                </Card>

                <div class="space-y-2">
                    <h2 class="font-semibold">Inhalt</h2>
                    <PageBlockEditor v-model="blocks" :media="media" :errors="form.errors as Record<string, string>" @media="remember" />
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
                <Card>
                    <CardHeader class="pb-3"><CardTitle class="text-base">Titelbild</CardTitle></CardHeader>
                    <CardContent class="space-y-2">
                        <button
                            type="button"
                            class="flex aspect-video w-full items-center justify-center overflow-hidden rounded-md border border-dashed bg-muted/30 hover:bg-accent"
                            @click="coverOpen = true"
                        >
                            <img
                                v-if="form.cover_media_id && media[form.cover_media_id]"
                                :src="media[form.cover_media_id].thumb"
                                class="size-full object-cover"
                                alt=""
                            />
                            <span v-else class="flex flex-col items-center gap-1 text-xs text-muted-foreground"
                                ><ImagePlus class="size-5" /> Bild wählen</span
                            >
                        </button>
                        <Button v-if="form.cover_media_id" type="button" variant="ghost" size="sm" @click="form.cover_media_id = null"
                            ><X /> Entfernen</Button
                        >
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base">Veröffentlichung</CardTitle>
                        <CardDescription v-if="page.type === 'home'">Die Startseite ist immer sichtbar.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <div v-if="page.type !== 'home'" class="flex items-center gap-3">
                            <Switch id="page-published" v-model:checked="form.is_published" />
                            <Label for="page-published" class="font-normal">Öffentlich sichtbar</Label>
                        </div>
                        <template v-if="page.type === 'custom'">
                            <!-- Untergeordnet: nicht veröffentlichte Seiten erscheinen ohnehin nicht im Menü -->
                            <div class="flex items-center gap-3 transition-opacity" :class="!form.is_published && 'opacity-50'">
                                <Switch id="page-menu" v-model:checked="form.show_in_menu" :disabled="!form.is_published" />
                                <Label for="page-menu" class="font-normal">Im Menü anzeigen</Label>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="slug" class="text-xs">Adresse</Label>
                                <div class="flex items-center gap-1 text-xs text-muted-foreground">
                                    /seite/<Input id="slug" v-model="form.slug" class="h-8 text-xs" />
                                </div>
                                <InputError :message="form.errors.slug" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="sort" class="text-xs">Reihenfolge im Menü</Label>
                                <Input id="sort" v-model.number="form.sort_order" type="number" min="0" class="h-8" />
                            </div>
                        </template>
                        <a :href="page.url" target="_blank" class="inline-flex items-center gap-1 text-sm text-primary hover:underline">
                            <ExternalLink class="size-3.5" /> Seite ansehen
                        </a>
                    </CardContent>
                </Card>

                <div class="flex flex-col gap-2">
                    <Button type="submit" :disabled="form.processing">Speichern</Button>
                    <Button variant="outline" as-child>
                        <Link :href="route('admin.pages.index')"><ArrowLeft /> Alle Seiten</Link>
                    </Button>
                    <Button v-if="page.type === 'custom'" type="button" variant="ghost" class="text-red-600" @click="destroy"
                        ><Trash2 /> Seite löschen</Button
                    >
                </div>
            </aside>
        </form>

        <MediaPicker
            v-model:open="coverOpen"
            :selected="form.cover_media_id ? [form.cover_media_id] : []"
            @select="
                (items) => {
                    remember(items);
                    form.cover_media_id = items[0]?.id ?? null;
                }
            "
        />
    </AppLayout>
</template>
