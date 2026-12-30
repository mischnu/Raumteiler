<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { passkeyErrorMessage } from '@/lib/passkeyError';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, LoaderCircle } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    hasPassword: boolean;
    hasPasskeys: boolean;
    providers: { id: string; name: string }[];
    next: string;
}>();

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => {
            form.reset();
        },
    });
};

const passkeySupported = ref(false);
const passkeyBusy = ref(false);
const passkeyError = ref<string | null>(null);
onMounted(() => (passkeySupported.value = Passkeys.isSupported()));

const showPasskey = computed(() => props.hasPasskeys && passkeySupported.value);
const hasAlternatives = computed(() => showPasskey.value || props.providers.length > 0);

async function confirmWithPasskey() {
    passkeyError.value = null;
    passkeyBusy.value = true;
    try {
        const res = await Passkeys.verify({ routes: { options: route('passkey.confirm-options'), submit: route('passkey.confirm') } });
        window.location.href = res.redirect || props.next;
    } catch (e) {
        console.error(e);
        passkeyError.value = passkeyErrorMessage(e, 'Die Bestätigung mit Passkey hat nicht geklappt.');
    } finally {
        passkeyBusy.value = false;
    }
}
</script>

<template>
    <AuthLayout title="Bestätigen" description="Dies ist ein geschützter Bereich. Bitte bestätige kurz, dass du es bist.">
        <Head title="Bestätigen" />

        <div v-if="hasAlternatives" class="grid gap-3">
            <Button v-if="showPasskey" type="button" class="h-11 w-full" :disabled="passkeyBusy" @click="confirmWithPasskey">
                <LoaderCircle v-if="passkeyBusy" class="animate-spin" />
                <Fingerprint v-else />
                Mit Passkey bestätigen
            </Button>
            <Button v-for="p in providers" :key="p.id" variant="outline" class="h-11 w-full" as-child>
                <a :href="route('social.redirect', { provider: p.id, next })"><SocialIcon :provider="p.id" /> Mit {{ p.name }} bestätigen</a>
            </Button>
            <InputError :message="passkeyError ?? undefined" />
        </div>

        <template v-if="hasPassword">
            <div v-if="hasAlternatives" class="relative text-center text-xs uppercase text-muted-foreground">
                <span class="absolute inset-x-0 top-1/2 border-t" />
                <span class="relative bg-background px-2">oder mit Passwort</span>
            </div>

            <form @submit.prevent="submit">
                <div class="space-y-6">
                    <div class="grid gap-2">
                        <Label htmlFor="password">Passwort</Label>
                        <Input
                            id="password"
                            type="password"
                            class="mt-1 block w-full"
                            v-model="form.password"
                            required
                            autocomplete="current-password"
                            :autofocus="!hasAlternatives"
                        />

                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="flex items-center">
                        <Button class="w-full" :variant="hasAlternatives ? 'outline' : 'default'" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            Passwort bestätigen
                        </Button>
                    </div>
                </div>
            </form>
        </template>

        <p v-if="!hasPassword && !hasAlternatives" class="text-center text-sm text-muted-foreground">
            Für dein Konto ist noch kein Anmeldeweg eingerichtet.
            <Link :href="route('security.edit')" class="text-primary underline-offset-4 hover:underline">Richte zuerst einen Anmeldeweg ein.</Link>
        </p>
    </AuthLayout>
</template>
