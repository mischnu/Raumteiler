<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useConfirm } from '@/composables/useConfirm';
import { http, HttpError } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { MediaItem } from '@/types';
import { Check, ImagePlus, LoaderCircle, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const confirm = useConfirm();

const props = withDefaults(defineProps<{ multiple?: boolean; selected?: number[] }>(), { multiple: false, selected: () => [] });
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ (e: 'select', items: MediaItem[]): void }>();

const items = ref<MediaItem[]>([]);
const chosen = ref<number[]>([]);
const loading = ref(false);
const uploading = ref(false);
const dragging = ref(false);
const error = ref<string | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

async function load() {
    loading.value = true;
    try {
        items.value = await http<MediaItem[]>(route('admin.media.index'));
    } finally {
        loading.value = false;
    }
}

watch(open, (v) => {
    if (!v) return;
    chosen.value = [...props.selected];
    error.value = null;
    load();
});

function xsrf(): string {
    const c = document.cookie.split('; ').find((x) => x.startsWith('XSRF-TOKEN='));
    return c ? decodeURIComponent(c.split('=')[1]) : '';
}

async function upload(files: FileList | File[]) {
    const list = Array.from(files).filter((f) => f.type.startsWith('image/'));
    if (!list.length) return;
    uploading.value = true;
    error.value = null;
    const data = new FormData();
    list.forEach((f) => data.append('files[]', f));
    try {
        const res = await fetch(route('admin.media.store'), {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        });
        const json = await res.json();
        if (!res.ok) {
            error.value = Object.values((json.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? json.message ?? 'Upload fehlgeschlagen.';
            return;
        }
        const added = json as MediaItem[];
        items.value = [...added.map((m) => ({ ...m, used: 0 })), ...items.value];
        // Neu hochgeladene Bilder direkt auswählen
        chosen.value = props.multiple ? [...chosen.value, ...added.map((m) => m.id)] : [added[0].id];
    } catch {
        error.value = 'Upload fehlgeschlagen. Ist die Datei zu groß?';
    } finally {
        uploading.value = false;
    }
}

function onDrop(e: DragEvent) {
    dragging.value = false;
    if (e.dataTransfer?.files) upload(e.dataTransfer.files);
}

function toggle(id: number) {
    if (!props.multiple) {
        chosen.value = [id];
        return;
    }
    chosen.value = chosen.value.includes(id) ? chosen.value.filter((x) => x !== id) : [...chosen.value, id];
}

async function remove(item: MediaItem) {
    const ok = await confirm({
        title: `Bild „${item.name}“ löschen?`,
        description: 'Das Bild wird endgültig aus der Mediathek gelöscht.',
        confirmLabel: 'Ja, löschen',
        destructive: true,
    });
    if (!ok) return;
    try {
        await http(route('admin.media.destroy', item.id), { method: 'DELETE' });
        items.value = items.value.filter((m) => m.id !== item.id);
        chosen.value = chosen.value.filter((x) => x !== item.id);
    } catch (e) {
        error.value = e instanceof HttpError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Löschen fehlgeschlagen.';
    }
}

const chosenItems = computed(() => chosen.value.map((id) => items.value.find((m) => m.id === id)).filter((m): m is MediaItem => !!m));

function confirmSelection() {
    emit('select', chosenItems.value);
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="flex max-h-[90svh] flex-col sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>{{ multiple ? 'Bilder auswählen' : 'Bild auswählen' }}</DialogTitle>
                <DialogDescription>
                    Bilder werden beim Hochladen verkleinert, Kameradaten und GPS-Position entfernt. JPG, PNG oder WebP, bis 15 MB.
                </DialogDescription>
            </DialogHeader>

            <label
                :class="
                    cn(
                        'flex cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed p-5 text-sm transition',
                        dragging ? 'border-primary bg-primary/5' : 'hover:bg-accent',
                    )
                "
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="onDrop"
            >
                <LoaderCircle v-if="uploading" class="size-6 animate-spin text-muted-foreground" />
                <ImagePlus v-else class="size-6 text-muted-foreground" />
                <span>{{ uploading ? 'Wird hochgeladen …' : 'Bilder hierher ziehen oder klicken' }}</span>
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    class="sr-only"
                    @change="upload(($event.target as HTMLInputElement).files ?? [])"
                />
            </label>
            <p v-if="error" class="text-sm text-red-600 dark:text-red-500">{{ error }}</p>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <p v-if="loading" class="py-8 text-center text-sm text-muted-foreground">Lädt …</p>
                <p v-else-if="!items.length" class="py-8 text-center text-sm text-muted-foreground">Noch keine Bilder hochgeladen.</p>
                <div v-else class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                    <div v-for="m in items" :key="m.id" class="group relative">
                        <button
                            type="button"
                            :class="
                                cn(
                                    'block aspect-square w-full overflow-hidden rounded-md ring-offset-2 ring-offset-background transition',
                                    chosen.includes(m.id) ? 'ring-2 ring-primary' : 'hover:opacity-90',
                                )
                            "
                            :aria-pressed="chosen.includes(m.id)"
                            :title="m.name"
                            @click="toggle(m.id)"
                        >
                            <img :src="m.thumb" :alt="m.name" loading="lazy" class="size-full object-cover" />
                        </button>
                        <span v-if="chosen.includes(m.id)" class="absolute left-1 top-1 rounded-full bg-primary p-0.5 text-primary-foreground">
                            <Check class="size-3.5" />
                        </span>
                        <button
                            v-if="!m.used"
                            type="button"
                            class="absolute right-1 top-1 hidden rounded-full bg-black/60 p-1 text-white hover:bg-red-600 group-hover:block"
                            aria-label="Bild löschen"
                            @click="remove(m)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                </div>
            </div>

            <DialogFooter class="items-center gap-2">
                <span class="mr-auto text-xs text-muted-foreground">{{ chosen.length }} ausgewählt</span>
                <Button variant="outline" @click="open = false">Abbrechen</Button>
                <Button :disabled="!chosen.length" @click="confirmSelection">Übernehmen</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
