<script setup lang="ts">
import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Info, X } from 'lucide-vue-next';
import { onBeforeUnmount, ref, watch } from 'vue';

const page = usePage<SharedData>();
const message = ref<{ text: string; kind: 'success' | 'info' } | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

function show() {
    const flash = page.props.flash ?? {};
    const text = flash.success || flash.status;
    if (!text) return;
    message.value = { text, kind: flash.success ? 'success' : 'info' };
    clearTimeout(timer);
    timer = setTimeout(() => (message.value = null), 6000);
}

watch(() => page.props.flash, show, { immediate: true, deep: true });
const off = router.on('navigate', () => show());
onBeforeUnmount(() => {
    off();
    clearTimeout(timer);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div
                v-if="message"
                role="status"
                aria-live="polite"
                class="fixed bottom-4 left-1/2 z-[100] flex w-[calc(100%-2rem)] max-w-md -translate-x-1/2 items-start gap-3 rounded-xl border bg-background p-4 shadow-lg sm:left-auto sm:right-4 sm:translate-x-0"
            >
                <CheckCircle2 v-if="message.kind === 'success'" class="mt-0.5 size-5 shrink-0 text-emerald-600" />
                <Info v-else class="mt-0.5 size-5 shrink-0 text-primary" />
                <p class="flex-1 text-sm">{{ message.text }}</p>
                <button class="text-muted-foreground hover:text-foreground" aria-label="Schließen" @click="message = null">
                    <X class="size-4" />
                </button>
            </div>
        </Transition>
    </Teleport>
</template>
