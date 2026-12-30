<script setup lang="ts">
import PublicPage from '@/components/PublicPage.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import type { RenderedPage } from '@/types';

defineProps<{ page: RenderedPage }>();
</script>

<template>
    <PublicLayout>
        <PublicPage :page="page" />
    </PublicLayout>
</template>
