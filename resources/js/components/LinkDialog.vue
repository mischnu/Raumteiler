<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ExternalLink } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

/**
 * Link einfügen (Seiteneditor): Linktext + Adresse, mit Prüfung der Adresse.
 * Gibt beim Bestätigen { text, url } zurück; die Adresse ist dann bereinigt.
 */
const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{ initialText: string }>();
const emit = defineEmits<{ submit: [link: { text: string; url: string }] }>();

const text = ref('');
const url = ref('');
const error = ref<string | null>(null);
// Nach dem Einfügen bleibt der Cursor im Text, statt auf den Link-Button zurückzuspringen
let submitted = false;
const onCloseAutoFocus = (e: Event) => {
    if (submitted) e.preventDefault();
    submitted = false;
};
const urlInput = ref<InstanceType<typeof Input> | null>(null);

watch(open, async (isOpen) => {
    if (!isOpen) return;
    text.value = props.initialText;
    url.value = '';
    error.value = null;
    await nextTick();
    (urlInput.value?.$el as HTMLInputElement | undefined)?.focus();
});

/** Ergänzt „https://“ bei Eingaben wie „www.example.org“; null = ungültig. */
function normalize(raw: string): string | null {
    const value = raw.trim();
    if (/^https?:\/\/[^\s/]+\.[^\s]+/i.test(value) || /^https?:\/\/localhost/i.test(value)) return value;
    if (/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i.test(value)) return value;
    if (/^\/[^\s]*$/.test(value)) return value;
    if (/^[^\s@/]+@[^\s@]+\.[^\s@]+$/.test(value)) return `mailto:${value}`;
    if (/^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)+(\/\S*)?$/i.test(value)) return `https://${value}`;
    return null;
}

const external = computed(() => {
    const normalized = normalize(url.value);
    if (!normalized || !/^https?:\/\//i.test(normalized)) return false;
    try {
        return new URL(normalized).host !== window.location.host;
    } catch {
        return false;
    }
});

function submit() {
    const normalized = normalize(url.value);
    if (!normalized) {
        error.value = 'Bitte gib eine Adresse wie https://example.org, /raum/saal oder eine E-Mail-Adresse ein.';
        return;
    }
    submitted = true;
    emit('submit', { text: text.value.trim() || normalized.replace(/^(https?:\/\/|mailto:)/i, ''), url: normalized });
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md" @close-auto-focus="onCloseAutoFocus">
            <form class="space-y-5" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Link einfügen</DialogTitle>
                    <DialogDescription>Verlinke eine andere Website, eine Seite von Raumteiler oder eine E-Mail-Adresse.</DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="link-url">Adresse</Label>
                    <Input id="link-url" ref="urlInput" v-model="url" placeholder="https://example.org" autocomplete="off" @input="error = null" />
                    <InputError :message="error ?? undefined" />
                    <p v-if="external" class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <ExternalLink class="size-3.5" /> Öffnet sich auf der Website in einem neuen Tab.
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label for="link-text">Linktext</Label>
                    <Input id="link-text" v-model="text" placeholder="z. B. Mehr über uns" autocomplete="off" />
                    <p class="text-xs text-muted-foreground">Leer lassen, um die Adresse als Text anzuzeigen.</p>
                </div>

                <DialogFooter class="gap-2">
                    <Button type="button" variant="outline" @click="open = false">Abbrechen</Button>
                    <Button type="submit">Link einfügen</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
