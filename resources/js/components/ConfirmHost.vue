<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { confirmState, settleConfirm } from '@/composables/useConfirm';
import { computed } from 'vue';

// Schließen per Escape, Klick daneben oder „Abbrechen“ zählt als Nein.
const open = computed({
    get: () => confirmState.open,
    set: (value: boolean) => {
        if (!value) settleConfirm(false);
    },
});
</script>

<template>
    <ConfirmDialog
        v-model:open="open"
        :title="confirmState.options.title"
        :description="confirmState.options.description"
        :confirm-label="confirmState.options.confirmLabel ?? 'Ja'"
        :cancel-label="confirmState.options.cancelLabel ?? 'Abbrechen'"
        :destructive="confirmState.options.destructive ?? false"
        @confirm="settleConfirm(true)"
    />
</template>
