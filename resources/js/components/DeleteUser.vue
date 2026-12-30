<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

// Components
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Konto löschen. Mit Passwort: Passwort eingeben.
 * Ohne Passwort: erst Sicherheitsabfrage (Passkey, Apple/Google), dann „LÖSCHEN“ eintippen.
 */
const props = withDefaults(defineProps<{ hasPassword?: boolean; needsConfirmation?: boolean }>(), {
    hasPassword: true,
    needsConfirmation: false,
});

const open = ref(false);
const confirmInput = ref<InstanceType<typeof Input> | null>(null);

const form = useForm({
    password: '',
});

// Zurück von der Sicherheitsabfrage: Dialog direkt öffnen
onMounted(() => {
    if (!props.hasPassword && !props.needsConfirmation && new URLSearchParams(window.location.search).has('loeschen')) {
        open.value = true;
    }
});

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => (confirmInput.value?.$el as HTMLInputElement | undefined)?.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    open.value = false;
    form.clearErrors();
    form.reset();
};
</script>

<template>
    <div class="space-y-6">
        <HeadingSmall title="Konto löschen" description="Dein Konto dauerhaft löschen. Deine Buchungen bleiben für den Verein erhalten." />
        <div class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
            <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">Achtung</p>
                <p class="text-sm">Das Löschen lässt sich nicht rückgängig machen.</p>
            </div>

            <!-- Ohne Passwort und ohne frische Bestätigung: erst über die Sicherheitsabfrage -->
            <Button v-if="!hasPassword && needsConfirmation" variant="destructive" as-child>
                <Link :href="route('profile.confirm-delete')">Konto löschen</Link>
            </Button>
            <Button v-else variant="destructive" @click="open = true">Konto löschen</Button>

            <Dialog v-model:open="open">
                <DialogContent>
                    <form class="space-y-6" @submit.prevent="deleteUser">
                        <DialogHeader class="space-y-3">
                            <DialogTitle>Konto wirklich löschen?</DialogTitle>
                            <DialogDescription v-if="hasPassword">
                                Dein Zugang wird sofort und dauerhaft gelöscht. Bitte gib zur Bestätigung dein Passwort ein.
                            </DialogDescription>
                            <DialogDescription v-else>
                                Dein Zugang wird sofort und dauerhaft gelöscht. Bitte gib zur Bestätigung
                                <strong class="font-semibold text-foreground">LÖSCHEN</strong> ein.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid gap-2">
                            <Label for="delete-confirmation" class="sr-only">{{ hasPassword ? 'Passwort' : 'Bestätigung' }}</Label>
                            <Input
                                id="delete-confirmation"
                                ref="confirmInput"
                                v-model="form.password"
                                :type="hasPassword ? 'password' : 'text'"
                                name="password"
                                :placeholder="hasPassword ? 'Passwort' : 'LÖSCHEN'"
                                :autocomplete="hasPassword ? 'current-password' : 'off'"
                                :autocapitalize="hasPassword ? 'off' : 'characters'"
                                spellcheck="false"
                            />
                            <InputError :message="form.errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="secondary" @click="closeModal">Abbrechen</Button>
                            </DialogClose>
                            <Button type="submit" variant="destructive" :disabled="form.processing">Konto löschen</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
