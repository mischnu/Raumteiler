<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDateTime } from '@/lib/format';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    version: string;
    checkedAt: string | null;
    error: string | null;
    available: { version: string; news: { version: string; items: string[] }[]; problems: string[] } | null;
    /** Adresse eines angefangenen Updates */
    running: string | null;
}>();

const confirm = useConfirm();
const search = useForm({});
const install = useForm({});
const upload = useForm<{ package: File | null; manifest: File | null }>({ package: null, manifest: null });
const problem = (form: { errors: object }) => (form.errors as Record<string, string>).update;
const status = computed(() => (props.available ? `Version ${props.available.version} ist da` : 'Raumteiler ist aktuell'));

async function confirmed(version: string) {
    return confirm({
        title: `${version} installieren?`,
        description:
            'Vorher wird die Datenbank gesichert. Für etwa eine Minute sehen Besucher nur eine Wartungsseite. Klappt etwas nicht, stellt Raumteiler den alten Stand von selbst wieder her.',
        confirmLabel: 'Ja, installieren',
    });
}

async function start() {
    if (props.available && (await confirmed(`Version ${props.available.version}`))) install.post(route('admin.updates.store'));
}

async function startUpload() {
    if (await confirmed('Hochgeladenes Update')) upload.post(route('admin.updates.store'));
}

const file = (e: Event) => (e.target as HTMLInputElement).files?.[0] ?? null;
</script>

<template>
    <Head title="Updates" />
    <AppLayout :breadcrumbs="[{ title: 'Updates', href: '/admin/updates' }]">
        <div class="flex max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader title="Updates" :description="`Installiert ist Version ${version}.`" />

            <Card v-if="running">
                <CardHeader>
                    <CardTitle class="text-base">Ein Update ist noch nicht abgeschlossen</CardTitle>
                    <CardDescription>Öffne es, damit Raumteiler es zu Ende bringt.</CardDescription>
                </CardHeader>
                <CardContent>
                    <Button as-child><a :href="running">Update fortsetzen</a></Button>
                </CardContent>
            </Card>

            <template v-else>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ checkedAt ? status : 'Noch nicht gesucht' }}</CardTitle>
                        <CardDescription>
                            <template v-if="checkedAt">Zuletzt gesucht: {{ fmtDateTime(checkedAt) }}. </template>
                            Raumteiler sucht einmal am Tag nach einer neuen Version.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <section v-for="n in available?.news" :key="n.version" class="grid gap-1 text-sm">
                            <h3 class="font-medium">Neu in {{ n.version }}</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li v-for="item in n.items" :key="item">{{ item }}</li>
                            </ul>
                        </section>
                        <InputError v-for="p in available?.problems" :key="p" :message="p" />
                        <InputError :message="problem(install) ?? error ?? undefined" />
                        <div class="flex flex-wrap gap-2">
                            <Button v-if="available" :disabled="install.processing || available.problems.length > 0" @click="start">
                                Version {{ available.version }} installieren
                            </Button>
                            <Button variant="outline" :disabled="search.processing" @click="search.post(route('admin.updates.check'))">
                                {{ search.processing ? 'Sucht …' : 'Jetzt suchen' }}
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Update hochladen</CardTitle>
                        <CardDescription>
                            Nur nötig, wenn dein Server nichts herunterladen darf. Lade beide Dateien von der Download-Seite der neuen Version
                            herunter und wähl sie hier aus.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="grid gap-4" @submit.prevent="startUpload">
                            <div class="grid gap-2">
                                <Label for="package">Paket (raumteiler-….zip)</Label>
                                <Input id="package" type="file" accept=".zip" required @change="upload.package = file($event)" />
                                <InputError :message="upload.errors.package" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="manifest">Signatur (update.json)</Label>
                                <Input id="manifest" type="file" accept=".json" required @change="upload.manifest = file($event)" />
                                <InputError :message="upload.errors.manifest" />
                            </div>
                            <InputError :message="problem(upload)" />
                            <div>
                                <Button type="submit" variant="outline" :disabled="upload.processing">
                                    {{ upload.processing ? `Lädt hoch … ${upload.progress?.percentage ?? 0} %` : 'Hochladen und installieren' }}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </template>
        </div>
    </AppLayout>
</template>
