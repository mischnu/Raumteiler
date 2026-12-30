<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { fmtDate, fmtRelative } from '@/lib/format';
import { passkeyErrorMessage } from '@/lib/passkeyError';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, KeyRound, LoaderCircle, Lock, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const confirm = useConfirm();

const props = defineProps<{
    passkeys: { id: number; name: string; created_at: string | null; last_used_at: string | null }[];
    providers: { id: string; name: string }[];
    linked: { provider: string; email: string | null; created_at: string }[];
    hasPassword: boolean;
}>();

const page = usePage<{ errors: Record<string, string> }>();
const methodError = computed(() => page.props.errors?.login_methods);

// Anmeldewege: Passwort, Passkeys, verknüpfte (eingerichtete) Anbieter.
// Der letzte Weg lässt sich nicht entfernen – der Server prüft das zusätzlich.
const methodCount = computed(
    () => (props.hasPassword ? 1 : 0) + props.passkeys.length + props.linked.filter((l) => props.providers.some((p) => p.id === l.provider)).length,
);
const isLast = computed(() => methodCount.value <= 1);
const lastHint = 'Das ist dein letzter Anmeldeweg. Richte zuerst einen weiteren ein.';

// ---------- Passwort ----------
const passwordFormOpen = ref(false);
const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' });

function savePassword() {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            passwordFormOpen.value = false;
        },
        onError: (errors) => {
            if (errors.password) passwordForm.reset('password', 'password_confirmation');
            if (errors.current_password) passwordForm.reset('current_password');
        },
    });
}

async function removePassword() {
    const ok = await confirm({
        title: 'Passwort entfernen?',
        description:
            'Danach meldest du dich nur noch mit Passkey oder Apple/Google an. Über „Passwort vergessen?“ kannst du jederzeit wieder ein Passwort festlegen.',
        confirmLabel: 'Ja, Passwort entfernen',
        destructive: true,
    });
    if (ok) router.delete(route('password.destroy'), { preserveScroll: true });
}

// ---------- Passkeys ----------
const supported = ref(false);
// Nach der Einladung: Passkey-Einrichtung wurde abgebrochen oder ist fehlgeschlagen
const setupHint = ref(new URLSearchParams(window.location.search).has('einrichten'));
const name = ref('');
const busy = ref(false);
const error = ref<string | null>(null);

onMounted(() => {
    supported.value = Passkeys.isSupported();
    const ua = navigator.userAgent;
    name.value = /iPhone|iPad/.test(ua)
        ? 'iPhone/iPad'
        : /Mac/.test(ua)
          ? 'Mac'
          : /Android/.test(ua)
            ? 'Android'
            : /Windows/.test(ua)
              ? 'Windows-PC'
              : 'Mein Gerät';
});

async function addPasskey() {
    error.value = null;
    busy.value = true;
    try {
        await Passkeys.register({ name: name.value || 'Passkey' });
        router.reload({ only: ['passkeys'] });
    } catch (e) {
        console.error(e);
        error.value = passkeyErrorMessage(e, 'Der Passkey konnte nicht eingerichtet werden.');
    } finally {
        busy.value = false;
    }
}

async function removePasskey(id: number) {
    const ok = await confirm({
        title: 'Passkey entfernen?',
        description: 'Mit diesem Passkey kannst du dich danach nicht mehr anmelden.',
        confirmLabel: 'Ja, entfernen',
        destructive: true,
    });
    if (!ok) return;
    router.delete(route('passkey.destroy', id), { preserveScroll: true });
}

// ---------- Verknüpfte Konten ----------
function unlink(provider: string) {
    router.delete(route('social.unlink', provider), { preserveScroll: true });
}

const isLinked = (provider: string) => props.linked.some((l) => l.provider === provider);
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Sicherheit', href: '/settings/security' }]">
        <Head title="Sicherheit & Passkeys" />
        <SettingsLayout>
            <div v-if="setupHint && !passkeys.length && !hasPassword" class="rounded-lg border border-primary/20 bg-primary/5 p-4 text-sm">
                <p class="font-medium">Dein Zugang ist angelegt.</p>
                <p class="mt-1 text-muted-foreground">
                    Der Passkey wurde noch nicht eingerichtet. Versuche es unten noch einmal – oder lege ein Passwort fest.
                </p>
            </div>
            <div v-if="methodError" class="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">
                {{ methodError }}
            </div>

            <!-- Passwort -->
            <div class="space-y-6">
                <HeadingSmall
                    title="Passwort"
                    :description="
                        hasPassword
                            ? 'Anmeldung mit E-Mail-Adresse und Passwort.'
                            : 'Du meldest dich ohne Passwort an. Ein Passwort ist ein zusätzlicher Anmeldeweg.'
                    "
                />
                <div class="flex items-center gap-3 rounded-lg border p-3">
                    <Lock class="size-5 text-muted-foreground" />
                    <p class="min-w-0 flex-1 font-medium">{{ hasPassword ? 'Passwort ist eingerichtet' : 'Kein Passwort eingerichtet' }}</p>
                    <Button v-if="!passwordFormOpen" variant="outline" size="sm" @click="passwordFormOpen = true">
                        {{ hasPassword ? 'Ändern' : 'Passwort festlegen' }}
                    </Button>
                    <Button
                        v-if="hasPassword"
                        variant="ghost"
                        size="icon"
                        aria-label="Passwort entfernen"
                        :disabled="isLast"
                        :title="isLast ? lastHint : 'Passwort entfernen'"
                        @click="removePassword"
                        ><Trash2
                    /></Button>
                </div>

                <form v-if="passwordFormOpen" class="space-y-4 rounded-lg border p-4" @submit.prevent="savePassword">
                    <div v-if="hasPassword" class="grid gap-2">
                        <Label for="current_password">Aktuelles Passwort</Label>
                        <Input id="current_password" v-model="passwordForm.current_password" type="password" autocomplete="current-password" />
                        <InputError :message="passwordForm.errors.current_password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password">{{ hasPassword ? 'Neues Passwort' : 'Passwort' }}</Label>
                        <Input id="password" v-model="passwordForm.password" type="password" autocomplete="new-password" />
                        <InputError :message="passwordForm.errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password_confirmation">Passwort wiederholen</Label>
                        <Input id="password_confirmation" v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" />
                        <InputError :message="passwordForm.errors.password_confirmation" />
                    </div>
                    <div class="flex gap-2">
                        <Button :disabled="passwordForm.processing">
                            <LoaderCircle v-if="passwordForm.processing" class="animate-spin" />
                            Passwort speichern
                        </Button>
                        <Button type="button" variant="ghost" @click="((passwordFormOpen = false), passwordForm.reset(), passwordForm.clearErrors())">
                            Abbrechen
                        </Button>
                    </div>
                </form>
            </div>

            <!-- Passkeys -->
            <div class="space-y-6">
                <HeadingSmall
                    title="Passkeys"
                    description="Melde dich ohne Passwort an – mit Face ID, Touch ID, Windows Hello oder einem Sicherheitsschlüssel."
                />

                <ul v-if="passkeys.length" class="divide-y rounded-lg border">
                    <li v-for="p in passkeys" :key="p.id" class="flex items-center gap-3 p-3">
                        <KeyRound class="size-5 text-muted-foreground" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ p.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                Eingerichtet {{ p.created_at ? fmtDate(p.created_at) : '' }} · zuletzt genutzt {{ fmtRelative(p.last_used_at) }}
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Passkey entfernen"
                            :disabled="isLast"
                            :title="isLast ? lastHint : 'Passkey entfernen'"
                            @click="removePasskey(p.id)"
                            ><Trash2
                        /></Button>
                    </li>
                </ul>

                <div v-if="supported" class="flex flex-col gap-2 sm:flex-row">
                    <Input v-model="name" placeholder="Name des Geräts" aria-label="Name des Geräts" class="sm:max-w-xs" />
                    <Button :disabled="busy" @click="addPasskey">
                        <LoaderCircle v-if="busy" class="animate-spin" />
                        <Fingerprint v-else />
                        Passkey hinzufügen
                    </Button>
                </div>
                <p v-else class="text-sm text-muted-foreground">Dieser Browser unterstützt keine Passkeys.</p>
                <InputError :message="error ?? undefined" />
            </div>

            <!-- Verknüpfte Konten -->
            <div v-if="providers.length" class="space-y-6">
                <HeadingSmall title="Verknüpfte Konten" description="Melde dich mit einem bestehenden Konto bei Apple, Google oder Microsoft an." />
                <ul class="divide-y rounded-lg border">
                    <li v-for="p in providers" :key="p.id" class="flex items-center gap-3 p-3">
                        <SocialIcon :provider="p.id" />
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ p.name }}</p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ isLinked(p.id) ? linked.find((l) => l.provider === p.id)?.email || 'verknüpft' : 'nicht verknüpft' }}
                            </p>
                        </div>
                        <Button
                            v-if="isLinked(p.id)"
                            variant="outline"
                            size="sm"
                            :disabled="isLast"
                            :title="isLast ? lastHint : undefined"
                            @click="unlink(p.id)"
                            >Trennen</Button
                        >
                        <Button v-else size="sm" variant="outline" as-child>
                            <a :href="route('social.redirect', { provider: p.id, link: 1 })">Verknüpfen</a>
                        </Button>
                    </li>
                </ul>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
