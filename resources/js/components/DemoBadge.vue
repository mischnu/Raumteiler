<script setup lang="ts">
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';

/** small: next to the small line below the house name */
defineProps<{ small?: boolean }>();

const page = usePage<SharedData>();
</script>

<template>
    <span
        v-if="page.props.demoMode"
        class="inline-flex shrink-0 items-center bg-amber-400 font-bold uppercase tracking-wide text-amber-950"
        :class="small ? 'rounded px-1.5 text-[10px] leading-4' : 'rounded-md px-2 py-0.5 text-xs'"
        title="Es sind Demo-Daten geladen. E-Mails werden nur eingeschränkt verschickt."
    >
        Demo
    </span>
</template>
