<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { Head, router } from '@inertiajs/vue3';
import { CalendarPlus, Check, Copy, RefreshCw } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    publicUrl: string;
    clubs: { id: number; name: string; label: string; url: string; can_regenerate: boolean }[];
}>();

const copied = ref<string | null>(null);

async function copy(url: string) {
    try {
        await navigator.clipboard.writeText(url);
        copied.value = url;
        setTimeout(() => (copied.value === url ? (copied.value = null) : null), 2000);
    } catch {
        window.prompt('Link kopieren:', url);
    }
}

const webcal = (url: string) => url.replace(/^https?:\/\//, 'webcal://');

const regenerating = ref<{ id: number; label: string } | null>(null);
const confirmOpen = ref(false);
const busy = ref(false);

function askRegenerate(club: { id: number; label: string }) {
    regenerating.value = club;
    confirmOpen.value = true;
}

function regenerate() {
    if (!regenerating.value) return;
    busy.value = true;
    router.post(
        route('calendar-feeds.regenerate', regenerating.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => (confirmOpen.value = false),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Kalender-Abo', href: '/settings/calendar' }]">
        <Head title="Kalender-Abo" />
        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall
                    title="Kalender-Abo"
                    description="Abonniere die Belegung in deiner Kalender-App (Apple Kalender, Google Kalender, Outlook …). Neue und geänderte Termine erscheinen dort automatisch."
                />

                <!-- Vereinsfeeds -->
                <div v-for="club in clubs" :key="club.id" class="space-y-3 rounded-lg border p-4">
                    <div>
                        <h3 class="font-medium">{{ club.name }}</h3>
                        <p class="text-sm text-muted-foreground">
                            Alle Termine in Räumen der {{ club.label }}, in gemeinsam genutzten Räumen und im ganzen Haus – mit allen Details, auch
                            vorgemerkte Termine. <strong class="font-medium text-foreground">Gib diesen Link nicht weiter</strong>, er ist dein
                            persönlicher Zugang.
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Input :model-value="club.url" readonly class="font-mono text-xs" @focus="($event.target as HTMLInputElement).select()" />
                        <Button variant="outline" size="icon" :title="copied === club.url ? 'Kopiert' : 'Link kopieren'" @click="copy(club.url)">
                            <Check v-if="copied === club.url" class="text-green-600" />
                            <Copy v-else />
                        </Button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button as="a" :href="webcal(club.url)" size="sm"><CalendarPlus /> In Kalender-App abonnieren</Button>
                        <Button v-if="club.can_regenerate" variant="ghost" size="sm" @click="askRegenerate(club)"
                            ><RefreshCw /> Link zurücksetzen</Button
                        >
                    </div>
                </div>

                <!-- Öffentlicher Feed -->
                <div class="space-y-3 rounded-lg border p-4">
                    <div>
                        <h3 class="font-medium">Gesamte Belegung (öffentlich)</h3>
                        <p class="text-sm text-muted-foreground">
                            Wie der öffentliche Belegungsplan: „Belegt“ bzw. freigegebene Titel, mit Raum. Diesen Link darfst du gern weitergeben.
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Input :model-value="publicUrl" readonly class="font-mono text-xs" @focus="($event.target as HTMLInputElement).select()" />
                        <Button variant="outline" size="icon" :title="copied === publicUrl ? 'Kopiert' : 'Link kopieren'" @click="copy(publicUrl)">
                            <Check v-if="copied === publicUrl" class="text-green-600" />
                            <Copy v-else />
                        </Button>
                    </div>
                    <Button as="a" :href="webcal(publicUrl)" size="sm" variant="outline"><CalendarPlus /> In Kalender-App abonnieren</Button>
                </div>

                <details class="rounded-lg border p-4 text-sm">
                    <summary class="cursor-pointer font-medium">So richtest du das Abo ein</summary>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-muted-foreground">
                        <li>
                            <strong class="text-foreground">iPhone, iPad, Mac, Outlook:</strong> „In Kalender-App abonnieren“ antippen und bestätigen.
                        </li>
                        <li>
                            <strong class="text-foreground">Google Kalender:</strong> Link kopieren, dann in Google Kalender am Computer links bei
                            „Weitere Kalender“ auf <em>+</em> → „Per URL“ und den Link einfügen.
                        </li>
                        <li>
                            Kalender-Apps holen Änderungen selbst ab – meist stündlich, Google Kalender teils nur alle paar Stunden. Termine kannst du
                            im Abo nur ansehen, nicht bearbeiten.
                        </li>
                    </ul>
                </details>
            </div>
        </SettingsLayout>

        <ConfirmDialog
            v-model:open="confirmOpen"
            destructive
            :busy="busy"
            :title="`Link für ${regenerating?.label ?? ''} zurücksetzen?`"
            confirm-label="Ja, Link zurücksetzen"
            @confirm="regenerate"
        >
            Der bisherige Link funktioniert danach sofort nicht mehr. Alle, die den Vereinskalender abonniert haben, müssen das Abo mit dem neuen Link
            neu einrichten.
        </ConfirmDialog>
    </AppLayout>
</template>
