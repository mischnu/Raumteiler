<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import LinkDialog from '@/components/LinkDialog.vue';
import MediaPicker from '@/components/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { http } from '@/lib/http';
import type { MediaItem } from '@/types';
import {
    ArrowDown,
    ArrowUp,
    Bold,
    ChevronLeft,
    ChevronRight,
    Eye,
    Heading2,
    Heading3,
    Image,
    Images,
    Italic,
    Link2,
    List,
    Pencil,
    Trash2,
    Type,
    X,
} from 'lucide-vue-next';
import { nextTick, reactive, ref } from 'vue';

const confirm = useConfirm();

export type EditorBlock =
    | { uid: string; type: 'text'; text: string }
    | { uid: string; type: 'image'; media_id: number | null; caption: string | null }
    | { uid: string; type: 'gallery'; media_ids: number[]; caption: string | null };

const blocks = defineModel<EditorBlock[]>({ required: true });
const props = defineProps<{ media: Record<number, MediaItem>; errors?: Record<string, string> }>();
const emit = defineEmits<{ (e: 'media', items: MediaItem[]): void }>();

const uid = () => Math.random().toString(36).slice(2, 10);

function add(type: EditorBlock['type']) {
    const block: EditorBlock =
        type === 'text'
            ? { uid: uid(), type, text: '' }
            : type === 'image'
              ? { uid: uid(), type, media_id: null, caption: null }
              : { uid: uid(), type, media_ids: [], caption: null };
    blocks.value = [...blocks.value, block];
    if (type !== 'text') pick(blocks.value.length - 1);
}

function move(i: number, step: number) {
    const list = [...blocks.value];
    const [b] = list.splice(i, 1);
    list.splice(i + step, 0, b);
    blocks.value = list;
}

async function remove(i: number) {
    const ok = await confirm({
        title: 'Baustein entfernen?',
        description: 'Endgültig weg ist er erst, wenn du die Seite speicherst.',
        confirmLabel: 'Ja, entfernen',
        destructive: true,
    });
    if (!ok) return;
    blocks.value = blocks.value.filter((_, j) => j !== i);
}

// ---------- Bilder auswählen ----------
const picker = reactive({ open: false, index: -1, multiple: false, selected: [] as number[] });

function pick(i: number) {
    const b = blocks.value[i];
    picker.index = i;
    picker.multiple = b.type === 'gallery';
    picker.selected = b.type === 'gallery' ? [...b.media_ids] : b.type === 'image' && b.media_id ? [b.media_id] : [];
    picker.open = true;
}

function onPicked(items: MediaItem[]) {
    emit('media', items);
    const b = blocks.value[picker.index];
    if (b?.type === 'image') b.media_id = items[0]?.id ?? null;
    if (b?.type === 'gallery') {
        // Bisherige Reihenfolge behalten, neu gewählte Bilder hinten anhängen
        const ids = items.map((m) => m.id);
        const kept = b.media_ids.filter((id) => ids.includes(id));
        b.media_ids = [...kept, ...ids.filter((id) => !kept.includes(id))];
    }
}

function removeFromGallery(b: GalleryBlock, id: number) {
    b.media_ids = b.media_ids.filter((x) => x !== id);
}

// ---------- Galerie: Reihenfolge per Drag & Drop (und Pfeilen für Touch) ----------
type GalleryBlock = Extract<EditorBlock, { type: 'gallery' }>;
const dragging = ref<{ block: string; id: number } | null>(null);

function onDragStart(e: DragEvent, b: GalleryBlock, id: number) {
    dragging.value = { block: b.uid, id };
    if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(id));
    }
}

function onDragEnter(b: GalleryBlock, id: number) {
    const d = dragging.value;
    if (!d || d.block !== b.uid || d.id === id) return;
    const list = [...b.media_ids];
    const from = list.indexOf(d.id);
    const to = list.indexOf(id);
    list.splice(from, 1);
    list.splice(to, 0, d.id);
    b.media_ids = list;
}

function moveImage(b: GalleryBlock, index: number, step: number) {
    const to = index + step;
    if (to < 0 || to >= b.media_ids.length) return;
    const list = [...b.media_ids];
    [list[index], list[to]] = [list[to], list[index]];
    b.media_ids = list;
}

// ---------- Text: Formatierungshilfen ----------
const textareas = ref<Record<string, HTMLTextAreaElement | null>>({});
const previews = reactive<Record<string, string | null>>({});

async function format(b: Extract<EditorBlock, { type: 'text' }>, kind: 'bold' | 'italic' | 'h2' | 'h3' | 'list' | 'link') {
    const el = textareas.value[b.uid];
    const start = el?.selectionStart ?? b.text.length;
    const end = el?.selectionEnd ?? b.text.length;
    const sel = b.text.slice(start, end);
    const lineStart = b.text.lastIndexOf('\n', start - 1) + 1;

    let insert: string;
    let from = start;
    let to = end;
    switch (kind) {
        case 'bold':
            insert = `**${sel || 'fett'}**`;
            break;
        case 'italic':
            insert = `*${sel || 'kursiv'}*`;
            break;
        case 'link':
            // Dialog öffnen; eingefügt wird in insertLink()
            link.block = b;
            link.start = start;
            link.end = end;
            link.text = sel;
            link.open = true;
            return;
        case 'h2':
        case 'h3':
            // Replace an existing heading marker, so that switching levels doesn't stack them
            from = lineStart;
            to = lineStart + (b.text.slice(lineStart).match(/^#{1,6}[ \t]+/)?.[0].length ?? 0);
            insert = kind === 'h2' ? '## ' : '### ';
            break;
        case 'list':
            insert = (sel || 'Punkt')
                .split('\n')
                .map((l) => `- ${l}`)
                .join('\n');
            break;
    }
    b.text = b.text.slice(0, from) + insert + b.text.slice(to);
    await nextTick();
    el?.focus();
    el?.setSelectionRange(from + insert.length, from + insert.length);
}

// ---------- Link-Dialog ----------
const link = reactive({ open: false, text: '', start: 0, end: 0, block: null as Extract<EditorBlock, { type: 'text' }> | null });

async function insertLink({ text, url }: { text: string; url: string }) {
    const b = link.block;
    if (!b) return;
    const label = text.replace(/([[\]])/g, '\\$1');
    const target = /[\s()<>]/.test(url) ? `<${url.replace(/\s/g, '%20')}>` : url;
    const insert = `[${label}](${target})`;
    b.text = b.text.slice(0, link.start) + insert + b.text.slice(link.end);
    await nextTick();
    const el = textareas.value[b.uid];
    el?.focus();
    el?.setSelectionRange(link.start + insert.length, link.start + insert.length);
}

async function togglePreview(b: Extract<EditorBlock, { type: 'text' }>) {
    if (previews[b.uid] != null) {
        previews[b.uid] = null;
        return;
    }
    const res = await http<{ html: string }>(route('admin.pages.markdown'), { body: { text: b.text } });
    previews[b.uid] = res.html;
}

const err = (i: number, field: string) => props.errors?.[`blocks.${i}.${field}`];
</script>

<template>
    <div class="space-y-3">
        <Card v-for="(b, i) in blocks" :key="b.uid">
            <CardContent class="space-y-3 p-4">
                <div class="flex items-center gap-2">
                    <span class="flex items-center gap-1.5 text-sm font-medium">
                        <Type v-if="b.type === 'text'" class="size-4 text-muted-foreground" />
                        <Image v-else-if="b.type === 'image'" class="size-4 text-muted-foreground" />
                        <Images v-else class="size-4 text-muted-foreground" />
                        {{ b.type === 'text' ? 'Text' : b.type === 'image' ? 'Bild' : 'Galerie' }}
                    </span>
                    <div class="ml-auto flex gap-1">
                        <Button variant="ghost" size="icon" class="size-8" :disabled="i === 0" aria-label="Nach oben" @click="move(i, -1)"
                            ><ArrowUp
                        /></Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :disabled="i === blocks.length - 1"
                            aria-label="Nach unten"
                            @click="move(i, 1)"
                        >
                            <ArrowDown />
                        </Button>
                        <Button variant="ghost" size="icon" class="size-8" aria-label="Baustein entfernen" @click="remove(i)"><Trash2 /></Button>
                    </div>
                </div>

                <!-- Text -->
                <template v-if="b.type === 'text'">
                    <div class="flex flex-wrap gap-1">
                        <Button type="button" variant="outline" size="sm" title="Fett" @click="format(b, 'bold')"><Bold /></Button>
                        <Button type="button" variant="outline" size="sm" title="Kursiv" @click="format(b, 'italic')"><Italic /></Button>
                        <Button type="button" variant="outline" size="sm" title="Zwischenüberschrift (H2)" @click="format(b, 'h2')"
                            ><Heading2
                        /></Button>
                        <Button type="button" variant="outline" size="sm" title="Kleinere Zwischenüberschrift (H3)" @click="format(b, 'h3')"
                            ><Heading3
                        /></Button>
                        <Button type="button" variant="outline" size="sm" title="Aufzählung" @click="format(b, 'list')"><List /></Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            title="Link einfügen – Links auf andere Websites öffnen in einem neuen Tab"
                            @click="format(b, 'link')"
                            ><Link2
                        /></Button>
                        <Button type="button" variant="ghost" size="sm" class="ml-auto" @click="togglePreview(b)">
                            <Pencil v-if="previews[b.uid] != null" /><Eye v-else /> {{ previews[b.uid] != null ? 'Bearbeiten' : 'Vorschau' }}
                        </Button>
                    </div>
                    <div v-if="previews[b.uid] != null" class="page-prose min-h-24 rounded-md border bg-muted/30 p-3" v-html="previews[b.uid]" />
                    <textarea
                        v-else
                        :ref="(el) => (textareas[b.uid] = el as HTMLTextAreaElement)"
                        v-model="b.text"
                        rows="6"
                        class="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm leading-relaxed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        placeholder="Text … (**fett**, *kursiv*, ## Überschrift, - Aufzählung, [Link](https://…))"
                    />
                    <InputError :message="err(i, 'text')" />
                </template>

                <!-- Bild -->
                <template v-else-if="b.type === 'image'">
                    <button
                        type="button"
                        class="flex w-full items-center justify-center overflow-hidden rounded-md border border-dashed bg-muted/30 hover:bg-accent"
                        @click="pick(i)"
                    >
                        <img v-if="b.media_id && media[b.media_id]" :src="media[b.media_id].thumb" class="max-h-64 object-contain" alt="" />
                        <span v-else class="py-10 text-sm text-muted-foreground">Bild auswählen …</span>
                    </button>
                    <Input v-model="b.caption" placeholder="Bildunterschrift (optional)" />
                    <InputError :message="err(i, 'media_id')" />
                </template>

                <!-- Galerie -->
                <template v-else>
                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                        <div
                            v-for="(id, n) in b.media_ids"
                            :key="id"
                            draggable="true"
                            :class="[
                                'group relative aspect-square cursor-grab overflow-hidden rounded-md bg-muted transition active:cursor-grabbing',
                                dragging?.block === b.uid && dragging.id === id && 'opacity-40 ring-2 ring-primary',
                            ]"
                            title="Ziehen, um die Reihenfolge zu ändern"
                            @dragstart="onDragStart($event, b, id)"
                            @dragenter="onDragEnter(b, id)"
                            @dragover.prevent
                            @drop.prevent
                            @dragend="dragging = null"
                        >
                            <img
                                v-if="media[id]"
                                :src="media[id].thumb"
                                class="pointer-events-none size-full object-cover"
                                alt=""
                                draggable="false"
                            />
                            <div class="absolute inset-x-1 bottom-1 hidden justify-between group-focus-within:flex group-hover:flex">
                                <button
                                    type="button"
                                    class="rounded-full bg-black/60 p-0.5 text-white disabled:opacity-30"
                                    aria-label="Nach vorne"
                                    :disabled="n === 0"
                                    @click="moveImage(b, n, -1)"
                                >
                                    <ChevronLeft class="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-full bg-black/60 p-0.5 text-white disabled:opacity-30"
                                    aria-label="Nach hinten"
                                    :disabled="n === b.media_ids.length - 1"
                                    @click="moveImage(b, n, 1)"
                                >
                                    <ChevronRight class="size-3.5" />
                                </button>
                            </div>
                            <button
                                type="button"
                                class="absolute right-1 top-1 hidden rounded-full bg-black/60 p-0.5 text-white group-hover:block"
                                aria-label="Aus Galerie entfernen"
                                @click="removeFromGallery(b, id)"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                        <button
                            type="button"
                            class="flex aspect-square items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground hover:bg-accent"
                            @click="pick(i)"
                        >
                            Bilder wählen
                        </button>
                    </div>
                    <p v-if="b.media_ids.length > 1" class="text-xs text-muted-foreground">Ziehe die Bilder, um ihre Reihenfolge zu ändern.</p>
                    <Input v-model="b.caption" placeholder="Beschreibung der Galerie (optional)" />
                    <InputError :message="err(i, 'media_ids')" />
                </template>
            </CardContent>
        </Card>

        <div class="flex flex-wrap gap-2 rounded-lg border border-dashed p-3">
            <span class="mr-2 self-center text-sm text-muted-foreground">Baustein hinzufügen:</span>
            <Button type="button" variant="outline" size="sm" @click="add('text')"><Type /> Text</Button>
            <Button type="button" variant="outline" size="sm" @click="add('image')"><Image /> Bild</Button>
            <Button type="button" variant="outline" size="sm" @click="add('gallery')"><Images /> Galerie</Button>
        </div>

        <MediaPicker v-model:open="picker.open" :multiple="picker.multiple" :selected="picker.selected" @select="onPicked" />
        <LinkDialog v-model:open="link.open" :initial-text="link.text" @submit="insertLink" />
    </div>
</template>
