<script setup lang="ts">
import type { Booking } from '@/types';
import { CheckCircle2, Clock } from 'lucide-vue-next';

defineProps<{ approvals: Booking['approvals'] }>();
</script>

<template>
    <div v-if="approvals.length" class="flex flex-wrap gap-1.5">
        <span
            v-for="a in approvals"
            :key="a.club"
            :title="a.approved ? (a.by ? `Zugestimmt von ${a.by}` : 'Zugestimmt') : 'Zustimmung ausstehend'"
            class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"
            :class="
                a.approved
                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                    : 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400'
            "
        >
            <span class="size-2 rounded-full" :style="{ backgroundColor: a.color }" />
            {{ a.club }}
            <CheckCircle2 v-if="a.approved" class="size-3" />
            <Clock v-else class="size-3" />
        </span>
    </div>
</template>
