<script setup lang="ts">
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/PublicLayout.vue';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';

defineProps<{ contactEmail: string | null }>();

const page = usePage<SharedData>();
</script>

<template>
    <Head title="Anfrage gesendet" />
    <PublicLayout>
        <div class="mx-auto flex max-w-lg flex-col items-center gap-4 py-16 text-center">
            <div class="flex size-16 items-center justify-center rounded-full bg-emerald-500/10">
                <CheckCircle2 class="size-9 text-emerald-600" />
            </div>
            <h1 class="text-2xl font-semibold">Vielen Dank für deine Anfrage!</h1>
            <p v-if="page.props.demoMode" class="text-muted-foreground">
                Die App läuft gerade im Demo-Modus: Du bekommst in der Regel keine E-Mails zu deiner Anfrage.
            </p>
            <p v-else class="text-muted-foreground">
                Du bekommst gleich eine Eingangsbestätigung per E-Mail. Sobald wir deine Anfrage geprüft haben, melden wir uns bei dir.
            </p>
            <p v-if="contactEmail" class="text-sm text-muted-foreground">
                Fragen? Schreib uns: <a :href="`mailto:${contactEmail}`" class="text-primary hover:underline">{{ contactEmail }}</a>
            </p>
            <Button variant="outline" as-child class="mt-4">
                <Link :href="route('home')">Zurück zum Belegungsplan</Link>
            </Button>
        </div>
    </PublicLayout>
</template>
