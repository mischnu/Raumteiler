<script setup lang="ts">
import PublicPage from '@/components/PublicPage.vue';
import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/PublicLayout.vue';
import type { RenderedPage, Room } from '@/types';
import { Link } from '@inertiajs/vue3';
import { DoorOpen } from 'lucide-vue-next';

defineProps<{
    page: RenderedPage;
    club: { name: string; color: string; rooms: { name: string; color: string; url: string | null }[] };
    sharedRooms: Room[];
}>();
</script>

<template>
    <PublicLayout>
        <PublicPage :page="page" kicker="Verein">
            <template #aside>
                <Card>
                    <CardContent class="space-y-3 p-5 text-sm">
                        <div class="flex items-center gap-2 font-medium">
                            <span class="size-3 rounded-full" :style="{ backgroundColor: club.color }" /> {{ club.name }}
                        </div>
                        <div v-if="club.rooms.length || sharedRooms.length" class="space-y-1.5">
                            <p class="flex items-center gap-2 text-muted-foreground"><DoorOpen class="size-4" /> Räume</p>
                            <ul class="space-y-1 pl-6">
                                <li v-for="r in club.rooms" :key="r.name" class="flex items-center gap-2">
                                    <span class="size-2.5 rounded-full" :style="{ backgroundColor: r.color }" />
                                    <Link v-if="r.url" :href="r.url" class="hover:underline">{{ r.name }}</Link>
                                    <span v-else>{{ r.name }}</span>
                                </li>
                                <li v-for="r in sharedRooms" :key="r.id" class="flex items-center gap-2 text-muted-foreground">
                                    <span class="size-2.5 rounded-full" :style="{ backgroundColor: r.color }" />
                                    <Link v-if="r.url" :href="r.url" class="hover:underline">{{ r.name }}</Link>
                                    <span v-else>{{ r.name }}</span>
                                    <span class="text-xs">(gemeinsam)</span>
                                </li>
                            </ul>
                        </div>
                    </CardContent>
                </Card>
            </template>
        </PublicPage>
    </PublicLayout>
</template>
