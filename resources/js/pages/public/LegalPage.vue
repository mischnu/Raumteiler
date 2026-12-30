<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; content: string | null }>();
</script>

<template>
    <Head :title="title" />
    <PublicLayout>
        <article class="mx-auto max-w-3xl space-y-4">
            <h1 class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
            <!-- Bewusst als Text (kein HTML), um Script-Injection auszuschließen -->
            <div v-if="content" class="whitespace-pre-line leading-relaxed text-muted-foreground">{{ content }}</div>
            <p v-else class="text-muted-foreground">Dieser Inhalt wurde noch nicht hinterlegt.</p>
        </article>
    </PublicLayout>
</template>
