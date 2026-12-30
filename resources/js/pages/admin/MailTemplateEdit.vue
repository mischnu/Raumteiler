<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { http } from '@/lib/http';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ArrowLeft, Braces, LoaderCircle, RotateCcw, Send } from 'lucide-vue-next';
import { nextTick, onMounted, ref, watch } from 'vue';

const confirm = useConfirm();

const props = defineProps<{
    template: {
        key: string;
        label: string;
        group: string;
        description: string;
        has_button: boolean;
        subject: string;
        body: string;
        button: string | null;
        customized: boolean;
        default: { subject: string; body: string; button: string | null };
    };
    placeholders: { name: string; description: string }[];
}>();

const form = useForm({
    subject: props.template.subject,
    body: props.template.body,
    button: props.template.button ?? '',
});

// ---------- Platzhalter einfügen ----------
const bodyEl = ref<HTMLTextAreaElement | null>(null);
const subjectEl = ref<HTMLInputElement | null>(null);
const lastFocus = ref<'subject' | 'body'>('body');

async function insert(token: string) {
    const text = `{${token}}`;
    const field = lastFocus.value;
    const el = field === 'body' ? bodyEl.value : subjectEl.value;
    const value = form[field];
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    form[field] = value.slice(0, start) + text + value.slice(end);
    await nextTick();
    el?.focus();
    el?.setSelectionRange(start + text.length, start + text.length);
}

// ---------- Vorschau ----------
const preview = ref<{ subject: string; html: string } | null>(null);
const loading = ref(false);
const updatePreview = useDebounceFn(async () => {
    loading.value = true;
    try {
        preview.value = await http(route('admin.mail-templates.preview', props.template.key), { body: { ...form.data() } });
    } catch {
        /* Vorschau ist optional */
    } finally {
        loading.value = false;
    }
}, 400);
watch(() => form.data(), updatePreview, { deep: true });
onMounted(updatePreview);

// ---------- Aktionen ----------
const save = () => form.put(route('admin.mail-templates.update', props.template.key), { preserveScroll: true });

function sendTest() {
    form.post(route('admin.mail-templates.test', props.template.key), { preserveScroll: true });
}

async function reset() {
    const ok = await confirm({
        title: 'Vorlage zurücksetzen?',
        description: 'Der Standardtext wird wiederhergestellt, deine Änderungen an dieser Vorlage gehen verloren.',
        confirmLabel: 'Ja, zurücksetzen',
        destructive: true,
    });
    if (!ok) return;
    router.delete(route('admin.mail-templates.destroy', props.template.key), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults({
                subject: props.template.default.subject,
                body: props.template.default.body,
                button: props.template.default.button ?? '',
            });
            form.reset();
        },
    });
}

function loadDefault() {
    form.subject = props.template.default.subject;
    form.body = props.template.default.body;
    form.button = props.template.default.button ?? '';
}
</script>

<template>
    <Head :title="`Vorlage: ${template.label}`" />
    <AppLayout
        :breadcrumbs="[
            { title: 'E-Mail-Vorlagen', href: '/admin/mail-vorlagen' },
            { title: template.label, href: '#' },
        ]"
    >
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="template.label" :description="template.description">
                <Badge v-if="template.customized">angepasst</Badge>
                <Badge v-else variant="muted">Standardtext</Badge>
                <Button variant="outline" as-child>
                    <Link :href="route('admin.mail-templates.index')"><ArrowLeft /> Alle Vorlagen</Link>
                </Button>
            </PageHeader>

            <div class="grid gap-6 xl:grid-cols-2">
                <!-- Editor -->
                <form class="space-y-6" @submit.prevent="save">
                    <Card>
                        <CardContent class="grid gap-4 p-6">
                            <div class="grid gap-2">
                                <Label for="subject">Betreff</Label>
                                <input
                                    id="subject"
                                    ref="subjectEl"
                                    v-model="form.subject"
                                    required
                                    class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 md:text-sm"
                                    @focus="lastFocus = 'subject'"
                                />
                                <InputError :message="form.errors.subject" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="body">Text</Label>
                                <textarea
                                    id="body"
                                    ref="bodyEl"
                                    v-model="form.body"
                                    rows="16"
                                    required
                                    spellcheck="true"
                                    class="flex w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-sm leading-relaxed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                    @focus="lastFocus = 'body'"
                                />
                                <InputError :message="form.errors.body" />
                                <p class="text-xs text-muted-foreground">
                                    Jede Zeile wird ein Absatz. <code>**fett**</code> hebt Text hervor.
                                    <template v-if="template.has_button"><code>{button}</code> auf einer eigenen Zeile setzt den Button.</template>
                                    Zeilen, deren Platzhalter alle leer sind (z. B. kein Preis), werden automatisch weggelassen.
                                </p>
                            </div>
                            <div v-if="template.has_button" class="grid gap-2">
                                <Label for="button">Button-Text</Label>
                                <Input id="button" v-model="form.button" />
                                <InputError :message="form.errors.button" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base"><Braces class="size-4" /> Platzhalter</CardTitle>
                            <CardDescription>Klicken fügt den Platzhalter an der Cursorposition ein (im Betreff oder Text).</CardDescription>
                        </CardHeader>
                        <CardContent class="grid gap-1.5 sm:grid-cols-2">
                            <button
                                v-for="p in placeholders"
                                :key="p.name"
                                type="button"
                                class="flex flex-col items-start rounded-md border px-3 py-2 text-left transition hover:border-primary/50 hover:bg-accent"
                                @mousedown.prevent
                                @click="insert(p.name)"
                            >
                                <code class="text-sm font-medium text-primary">{{ '{' + p.name + '}' }}</code>
                                <span class="text-xs text-muted-foreground">{{ p.description }}</span>
                            </button>
                        </CardContent>
                    </Card>

                    <div class="flex flex-wrap justify-between gap-2">
                        <div class="flex gap-2">
                            <Button v-if="template.customized" type="button" variant="ghost" @click="reset"
                                ><RotateCcw /> Auf Standard zurücksetzen</Button
                            >
                            <Button v-else-if="form.isDirty" type="button" variant="ghost" @click="loadDefault"
                                ><RotateCcw /> Änderungen verwerfen</Button
                            >
                        </div>
                        <div class="flex gap-2">
                            <Button type="button" variant="outline" :disabled="form.processing" @click="sendTest"><Send /> Test-Mail an mich</Button>
                            <Button type="submit" :disabled="form.processing">Speichern</Button>
                        </div>
                    </div>
                </form>

                <!-- Vorschau -->
                <div class="space-y-2 xl:sticky xl:top-4 xl:self-start">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-muted-foreground">Vorschau mit Beispieldaten</h2>
                        <LoaderCircle v-if="loading" class="size-4 animate-spin text-muted-foreground" />
                    </div>
                    <Card class="overflow-hidden">
                        <div class="border-b bg-muted/50 px-4 py-3 text-sm">
                            <span class="text-muted-foreground">Betreff:</span> <span class="font-medium">{{ preview?.subject ?? '…' }}</span>
                        </div>
                        <iframe v-if="preview" :srcdoc="preview.html" sandbox="" title="Vorschau der E-Mail" class="h-[640px] w-full bg-white" />
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
