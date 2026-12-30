<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { statusLabels } from '@/lib/format';
import { computed } from 'vue';

const props = defineProps<{ status: string }>();

const variant = computed(() => {
    switch (props.status) {
        case 'confirmed':
        case 'accepted':
            return 'success';
        case 'pending':
        case 'new':
            return 'warning';
        case 'rejected':
        case 'declined':
            return 'danger';
        default:
            return 'muted';
    }
});
</script>

<template>
    <Badge :variant="variant">{{ statusLabels[status] ?? status }}</Badge>
</template>
