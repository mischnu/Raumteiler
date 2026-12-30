<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import DemoBadge from '@/components/DemoBadge.vue';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';

const page = usePage<SharedData>();
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
        <AppLogoIcon class="size-5" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-semibold">{{ page.props.houseName }}</span>
        <span class="flex items-center gap-1.5 text-xs text-muted-foreground">Raumteiler <DemoBadge small /></span>
    </div>
</template>
