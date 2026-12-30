<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ icon?: Component; title: string; description?: string }>();
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-6 py-12 text-center">
        <component :is="icon" v-if="icon" class="mb-1 size-8 text-muted-foreground/70" />
        <p class="font-medium">{{ title }}</p>
        <p v-if="description" class="max-w-sm text-sm text-muted-foreground">{{ description }}</p>
        <slot />
    </div>
</template>
