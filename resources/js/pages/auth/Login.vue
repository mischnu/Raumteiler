<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { passkeyErrorMessage } from '@/lib/passkeyError';
import { Head, useForm } from '@inertiajs/vue3';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, LoaderCircle } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps<{
    status?: string;
    canResetPassword: boolean;
    socialProviders: { id: string; name: string }[];
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const passkeySupported = ref(false);
const passkeyBusy = ref(false);
const passkeyError = ref<string | null>(null);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};

function done(redirect?: string) {
    window.location.href = redirect || route('dashboard');
}

async function loginWithPasskey() {
    passkeyError.value = null;
    passkeyBusy.value = true;
    try {
        Passkeys.cancel();
        const res = await Passkeys.verify({ remember: () => form.remember });
        done(res.redirect);
    } catch (e) {
        console.error(e);
        passkeyError.value = passkeyErrorMessage(e, 'Anmeldung mit Passkey fehlgeschlagen. Ist für dieses Gerät ein Passkey eingerichtet?');
    } finally {
        passkeyBusy.value = false;
    }
}

onMounted(async () => {
    passkeySupported.value = Passkeys.isSupported();
    // Passkey-Vorschlag direkt im E-Mail-Feld (Conditional UI)
    if (passkeySupported.value && (await Passkeys.isAutofillSupported())) {
        Passkeys.autofill({ remember: () => form.remember })
            .then((res) => res && done(res.redirect))
            .catch(() => {});
    }
});
onBeforeUnmount(() => Passkeys.cancel());
</script>

<template>
    <AuthBase title="Anmelden" description="Melde dich im Mitgliederbereich an">
        <Head title="Anmelden" />

        <div v-if="status" class="rounded-lg border border-primary/20 bg-primary/5 p-3 text-center text-sm">
            {{ status }}
        </div>

        <div class="grid gap-3">
            <Button v-if="passkeySupported" type="button" variant="outline" class="h-11 w-full" :disabled="passkeyBusy" @click="loginWithPasskey">
                <LoaderCircle v-if="passkeyBusy" class="animate-spin" />
                <Fingerprint v-else />
                Mit Passkey anmelden
            </Button>
            <Button v-for="p in socialProviders" :key="p.id" variant="outline" class="h-11 w-full" as-child>
                <a :href="route('social.redirect', p.id)"><SocialIcon :provider="p.id" /> Mit {{ p.name }} anmelden</a>
            </Button>
            <InputError :message="passkeyError ?? undefined" />
        </div>

        <div v-if="passkeySupported || socialProviders.length" class="relative text-center text-xs uppercase text-muted-foreground">
            <span class="absolute inset-x-0 top-1/2 border-t" />
            <span class="relative bg-background px-2">oder mit E-Mail</span>
        </div>

        <form @submit.prevent="submit" class="flex flex-col gap-6">
            <div class="grid gap-5">
                <div class="grid gap-2">
                    <Label for="email">E-Mail-Adresse</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autofocus
                        autocomplete="email webauthn"
                        v-model="form.email"
                        placeholder="name@beispiel.de"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label for="password">Passwort</Label>
                        <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-sm"> Passwort vergessen? </TextLink>
                    </div>
                    <Input id="password" type="password" required autocomplete="current-password" v-model="form.password" placeholder="Passwort" />
                    <InputError :message="form.errors.password" />
                </div>

                <Label for="remember" class="flex items-center gap-3 font-normal">
                    <Checkbox id="remember" v-model:checked="form.remember" />
                    <span>Angemeldet bleiben</span>
                </Label>

                <Button type="submit" class="h-11 w-full" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Anmelden
                </Button>
            </div>

            <p class="text-center text-sm text-muted-foreground">
                Noch kein Zugang? Mitglieder erhalten eine Einladung von einem Admin.
                <br />
                <TextLink :href="route('public.request')">Als Gast einen Termin anfragen</TextLink>
            </p>
        </form>
    </AuthBase>
</template>
