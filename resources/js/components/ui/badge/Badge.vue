<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = withDefaults(defineProps<{ variant?: 'default' | 'secondary' | 'outline' | 'success' | 'warning' | 'danger' | 'muted'; class?: HTMLAttributes['class'] }>(), {
    variant: 'default',
});

const variants: Record<string, string> = {
    default: 'bg-primary/10 text-primary border-primary/20',
    secondary: 'bg-secondary text-secondary-foreground border-transparent',
    outline: 'border-border text-foreground',
    success: 'bg-emerald-500/10 text-emerald-700 border-emerald-500/20 dark:text-emerald-400',
    warning: 'bg-amber-500/10 text-amber-700 border-amber-500/25 dark:text-amber-400',
    danger: 'bg-red-500/10 text-red-700 border-red-500/20 dark:text-red-400',
    muted: 'bg-muted text-muted-foreground border-transparent',
};
</script>

<template>
    <span :class="cn('inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium', variants[props.variant], props.class)">
        <slot />
    </span>
</template>
