<script setup lang="ts">
import Lightbox from '@/components/Lightbox.vue';
import type { MediaItem, RenderedBlock } from '@/types';
import { ref } from 'vue';

defineProps<{ blocks: RenderedBlock[] }>();

const lightbox = ref<{ images: MediaItem[]; caption: string | null } | null>(null);
const lightboxIndex = ref<number | null>(null);

function open(images: MediaItem[], i: number, caption: string | null) {
    lightbox.value = { images, caption };
    lightboxIndex.value = i;
}
</script>

<template>
    <div class="space-y-8">
        <template v-for="(block, i) in blocks" :key="i">
            <!-- Text: serverseitig aus Markdown erzeugt, HTML-Eingaben entfernt -->
            <div v-if="block.type === 'text'" class="page-prose" v-html="block.html" />

            <figure v-else-if="block.type === 'image'" class="space-y-2">
                <button type="button" class="block w-full overflow-hidden rounded-xl" @click="open([block.image], 0, block.caption)">
                    <img
                        :src="block.image.url"
                        :alt="block.caption ?? block.image.name"
                        :width="block.image.width"
                        :height="block.image.height"
                        loading="lazy"
                        class="h-auto w-full object-cover transition hover:scale-[1.01]"
                    />
                </button>
                <figcaption v-if="block.caption" class="text-center text-sm text-muted-foreground">{{ block.caption }}</figcaption>
            </figure>

            <figure v-else-if="block.type === 'gallery'" class="space-y-2">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <button
                        v-for="(img, j) in block.images"
                        :key="img.id"
                        type="button"
                        class="group aspect-[4/3] overflow-hidden rounded-lg bg-muted"
                        :aria-label="`Bild ${j + 1} vergrößern`"
                        @click="open(block.images, j, block.caption)"
                    >
                        <img
                            :src="img.thumb"
                            :alt="img.name"
                            loading="lazy"
                            class="size-full object-cover transition duration-300 group-hover:scale-105"
                        />
                    </button>
                </div>
                <figcaption v-if="block.caption" class="text-center text-sm text-muted-foreground">{{ block.caption }}</figcaption>
            </figure>
        </template>

        <Lightbox v-if="lightbox" v-model:index="lightboxIndex" :images="lightbox.images" :caption="lightbox.caption" />
    </div>
</template>
