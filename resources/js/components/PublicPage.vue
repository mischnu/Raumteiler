<script setup lang="ts">
import PageContent from '@/components/PageContent.vue';
import type { RenderedPage } from '@/types';
import { Head } from '@inertiajs/vue3';
import { EyeOff } from 'lucide-vue-next';

defineProps<{ page: RenderedPage; kicker?: string }>();
</script>

<template>
    <Head :title="page.title" />
    <article class="mx-auto max-w-5xl">
        <div
            v-if="!page.is_published"
            class="mb-4 flex items-center gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-sm text-amber-700 dark:text-amber-400"
        >
            <EyeOff class="size-4" /> Entwurf – nur für Admins sichtbar.
        </div>

        <header class="mb-8 overflow-hidden rounded-2xl border bg-card">
            <div v-if="page.cover" class="aspect-[21/9] max-h-[380px] w-full overflow-hidden bg-muted">
                <img :src="page.cover.url" :alt="page.title" class="size-full object-cover" />
            </div>
            <div class="space-y-2 p-6 sm:p-8">
                <p v-if="kicker" class="text-sm font-medium text-primary">{{ kicker }}</p>
                <h1 class="text-3xl font-semibold tracking-tight">{{ page.title }}</h1>
                <p v-if="page.intro" class="max-w-3xl whitespace-pre-line text-muted-foreground">{{ page.intro }}</p>
            </div>
        </header>

        <div class="grid gap-8 lg:grid-cols-[1fr_280px]">
            <div class="min-w-0 space-y-8">
                <PageContent v-if="page.blocks.length" :blocks="page.blocks" />
                <slot />
            </div>
            <aside v-if="$slots.aside" class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <slot name="aside" />
            </aside>
        </div>
    </article>
</template>
