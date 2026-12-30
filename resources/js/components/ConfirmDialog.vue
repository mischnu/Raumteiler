<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { LoaderCircle, TriangleAlert } from 'lucide-vue-next';

/**
 * Bestätigungsdialog im Look der App (statt window.confirm).
 * Mit destructive=true: Warnsymbol und roter Bestätigen-Button.
 */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        destructive?: boolean;
        busy?: boolean;
    }>(),
    { confirmLabel: 'Ja', cancelLabel: 'Abbrechen', destructive: false, busy: false },
);

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="gap-3 sm:flex-row sm:items-start sm:gap-4 sm:text-left">
                <div
                    v-if="destructive"
                    class="mx-auto flex size-10 shrink-0 items-center justify-center rounded-full bg-destructive/10 text-destructive sm:mx-0"
                >
                    <TriangleAlert class="size-5" />
                </div>
                <div class="space-y-1.5">
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description || $slots.default">
                        <slot>{{ description }}</slot>
                    </DialogDescription>
                </div>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" :disabled="busy" @click="open = false">{{ cancelLabel }}</Button>
                <Button :variant="destructive ? 'destructive' : 'default'" :disabled="busy" @click="emit('confirm')">
                    <LoaderCircle v-if="busy" class="animate-spin" />
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
