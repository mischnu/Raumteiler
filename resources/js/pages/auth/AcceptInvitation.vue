<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { http, HttpError } from '@/lib/http';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, LoaderCircle } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{ token: string; name: string; email: string; providers: { id: string; name: string }[] }>();

const form = useForm({
    name: props.name,
    password: '',
    password_confirmation: '',
});

const page = usePage<{ errors: Record<string, string> }>();
const socialError = computed(() => page.props.errors?.social);

const passkeySupported = ref(false);
const passkeyBusy = ref(false);
const passkeyError = ref<string | null>(null);

onMounted(() => (passkeySupported.value = Passkeys.isSupported()));

const submit = () => form.post(route('invitation.accept', props.token), { onFinish: () => form.reset('password', 'password_confirmation') });

const socialUrl = (provider: string) => route('social.redirect', { provider, invitation: props.token, name: form.name });

function deviceName(): string {
    const ua = navigator.userAgent;
    return /iPhone|iPad/.test(ua)
        ? 'iPhone/iPad'
        : /Mac/.test(ua)
          ? 'Mac'
          : /Android/.test(ua)
            ? 'Android'
            : /Windows/.test(ua)
              ? 'Windows-PC'
              : 'Mein Gerät';
}

async function withPasskey() {
    passkeyError.value = null;
    form.clearErrors();
    if (!form.name.trim()) {
        form.setError('name', 'Bitte gib deinen Namen ein.');
        return;
    }
    passkeyBusy.value = true;

    // 1) Konto anlegen und anmelden
    try {
        await http(route('invitation.accept-passkey', props.token), { body: { name: form.name } });
    } catch (e) {
        passkeyBusy.value = false;
        if (e instanceof HttpError && e.errors.name) form.setError('name', e.errors.name[0]);
        else passkeyError.value = e instanceof HttpError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Das hat nicht geklappt.';
        return;
    }

    // 2) Passkey registrieren – klappt das nicht, geht es auf der Sicherheitsseite weiter
    try {
        await Passkeys.register({ name: deviceName() });
        router.visit(route('dashboard'));
    } catch (e) {
        console.error(e);
        router.visit(route('security.edit', { einrichten: 1 }));
    }
}
</script>

<template>
    <AuthBase title="Willkommen bei Raumteiler" :description="`Richte deinen Zugang für ${email} ein.`">
        <Head title="Einladung annehmen" />

        <div class="grid gap-2">
            <Label for="name">Name</Label>
            <Input id="name" v-model="form.name" required autocomplete="name" />
            <InputError :message="form.errors.name" />
        </div>

        <div v-if="passkeySupported || providers.length" class="grid gap-3">
            <Button v-if="passkeySupported" type="button" class="h-11 w-full" :disabled="passkeyBusy" @click="withPasskey">
                <LoaderCircle v-if="passkeyBusy" class="animate-spin" />
                <Fingerprint v-else />
                Mit Passkey einrichten
            </Button>
            <p v-if="passkeySupported" class="-mt-1 text-center text-xs text-muted-foreground">
                Empfohlen: Anmeldung mit Face ID, Touch ID oder Windows Hello – ganz ohne Passwort.
            </p>
            <Button v-for="p in providers" :key="p.id" variant="outline" class="h-11 w-full" as-child>
                <a :href="socialUrl(p.id)"><SocialIcon :provider="p.id" /> Mit {{ p.name }} fortfahren</a>
            </Button>
            <InputError :message="passkeyError ?? socialError" />
        </div>

        <div v-if="passkeySupported || providers.length" class="relative text-center text-xs uppercase text-muted-foreground">
            <span class="absolute inset-x-0 top-1/2 border-t" />
            <span class="relative bg-background px-2">oder mit Passwort</span>
        </div>

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">E-Mail-Adresse</Label>
                <Input id="email" :model-value="email" disabled autocomplete="username" />
            </div>
            <div class="grid gap-2">
                <Label for="password">Passwort</Label>
                <Input id="password" v-model="form.password" type="password" required autocomplete="new-password" />
                <InputError :message="form.errors.password" />
            </div>
            <div class="grid gap-2">
                <Label for="password_confirmation">Passwort wiederholen</Label>
                <Input id="password_confirmation" v-model="form.password_confirmation" type="password" required autocomplete="new-password" />
            </div>
            <Button type="submit" variant="outline" class="h-11 w-full" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" />
                Mit Passwort einrichten
            </Button>
            <p class="text-center text-xs text-muted-foreground">
                Egal wie du dich entscheidest: Unter Einstellungen → Sicherheit kannst du später weitere Anmeldewege hinzufügen.
            </p>
        </form>
    </AuthBase>
</template>
