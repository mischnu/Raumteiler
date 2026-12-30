<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import DemoBadge from '@/components/DemoBadge.vue';
import FlashToast from '@/components/FlashToast.vue';
import { Button } from '@/components/ui/button';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { LogIn } from 'lucide-vue-next';

const page = usePage<SharedData>();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-gradient-to-b from-primary/[0.06] via-background to-background">
        <header class="sticky top-0 z-30 border-b bg-background/80 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4">
                <Link :href="route('home')" class="flex min-w-0 items-center gap-2.5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                        <AppLogoIcon class="size-5" />
                    </span>
                    <span class="min-w-0 leading-tight">
                        <span class="block truncate font-semibold">{{ page.props.houseName }}</span>
                        <span class="flex items-center gap-1.5 text-xs text-muted-foreground">Raumteiler <DemoBadge small /></span>
                    </span>
                </Link>
                <nav class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <Button v-for="m in page.props.menuPages" :key="m.url" variant="ghost" size="sm" as-child class="hidden md:inline-flex">
                        <Link :href="m.url">{{ m.title }}</Link>
                    </Button>
                    <Button variant="ghost" size="sm" as-child class="hidden sm:inline-flex">
                        <Link :href="route('public.request')">Anfrage stellen</Link>
                    </Button>
                    <Button v-if="page.props.auth.user" size="sm" as-child>
                        <Link :href="route('dashboard')" aria-label="Zum Mitgliederbereich">
                            <span class="hidden sm:inline">Zum Mitgliederbereich</span><span class="sm:hidden">Intern</span>
                        </Link>
                    </Button>
                    <Button v-else variant="outline" size="sm" as-child>
                        <Link :href="route('login')"><LogIn /> Anmelden</Link>
                    </Button>
                </nav>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
            <slot />
        </main>

        <footer class="border-t">
            <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-6 text-sm text-muted-foreground sm:flex-row">
                <span>© {{ new Date().getFullYear() }} {{ page.props.houseName }}</span>
                <div class="flex flex-wrap justify-center gap-4">
                    <Link v-for="m in page.props.menuPages" :key="m.url" :href="m.url" class="hover:text-foreground md:hidden">{{ m.title }}</Link>
                    <Link :href="route('imprint')" class="hover:text-foreground">Impressum</Link>
                    <Link :href="route('privacy')" class="hover:text-foreground">Datenschutz</Link>
                    <Link :href="route('about')" class="hover:text-foreground">Über Raumteiler</Link>
                </div>
            </div>
        </footer>
        <FlashToast />
    </div>
</template>
