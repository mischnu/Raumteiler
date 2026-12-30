<script setup lang="ts">
import type { MediaItem } from '@/types';
import { ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, watch } from 'vue';

const props = defineProps<{ images: MediaItem[]; caption?: string | null }>();
const index = defineModel<number | null>('index', { required: true });

const current = computed(() => (index.value === null ? null : props.images[index.value]));
const close = () => (index.value = null);
const go = (step: number) => {
    if (index.value === null) return;
    index.value = (index.value + step + props.images.length) % props.images.length;
};

function onKey(e: KeyboardEvent) {
    if (index.value === null) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowRight') go(1);
    if (e.key === 'ArrowLeft') go(-1);
}

// Wischen auf dem Handy
let touchX: number | null = null;
const onTouchStart = (e: TouchEvent) => (touchX = e.touches[0].clientX);
const onTouchEnd = (e: TouchEvent) => {
    if (touchX === null) return;
    const dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 40) go(dx < 0 ? 1 : -1);
    touchX = null;
};

watch(
    () => index.value !== null,
    (open) => {
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) window.addEventListener('keydown', onKey);
        else window.removeEventListener('keydown', onKey);
    },
    // Auch beim ersten Öffnen (Komponente wird bereits geöffnet eingeblendet)
    { immediate: true },
);
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="current"
                class="fixed inset-0 z-[200] flex flex-col bg-black/95 text-white"
                role="dialog"
                aria-modal="true"
                aria-label="Bildansicht"
                @click.self="close"
                @touchstart.passive="onTouchStart"
                @touchend="onTouchEnd"
            >
                <div class="flex items-center justify-between p-3 text-sm text-white/70">
                    <span>{{ (index ?? 0) + 1 }} / {{ images.length }}</span>
                    <button class="rounded-full p-2 hover:bg-white/10" aria-label="Schließen" @click="close"><X class="size-6" /></button>
                </div>
                <div class="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-16" @click.self="close">
                    <img :src="current.url" :alt="caption ?? current.name" class="max-h-full max-w-full rounded object-contain shadow-2xl" />
                    <button
                        v-if="images.length > 1"
                        class="absolute left-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-white/10 p-2 hover:bg-white/20 sm:block"
                        aria-label="Vorheriges Bild"
                        @click="go(-1)"
                    >
                        <ChevronLeft class="size-7" />
                    </button>
                    <button
                        v-if="images.length > 1"
                        class="absolute right-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-white/10 p-2 hover:bg-white/20 sm:block"
                        aria-label="Nächstes Bild"
                        @click="go(1)"
                    >
                        <ChevronRight class="size-7" />
                    </button>
                </div>
                <p v-if="caption" class="p-4 text-center text-sm text-white/80">{{ caption }}</p>
            </div>
        </Transition>
    </Teleport>
</template>
