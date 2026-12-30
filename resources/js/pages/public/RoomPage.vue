<script setup lang="ts">
import PublicPage from '@/components/PublicPage.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { fmtMoney } from '@/lib/format';
import type { RenderedPage } from '@/types';
import { Link } from '@inertiajs/vue3';
import { CalendarPlus, EyeOff, Landmark, Share2, Users } from 'lucide-vue-next';

defineProps<{
    page: RenderedPage;
    room: {
        id: number;
        name: string;
        capacity: number | null;
        color: string;
        price_per_hour: string | null;
        price_per_day: string | null;
        club: { name: string; url: string | null } | null;
        is_active: boolean;
        bookable_by_guests: boolean;
    };
}>();
</script>

<template>
    <PublicLayout>
        <PublicPage :page="page" kicker="Raum">
            <template #aside>
                <Card>
                    <CardContent class="space-y-3 p-5 text-sm">
                        <div class="flex items-center gap-2 font-medium">
                            <span class="size-3 rounded-full" :style="{ backgroundColor: room.color }" /> {{ room.name }}
                        </div>
                        <p v-if="room.capacity" class="flex items-center gap-2 text-muted-foreground">
                            <Users class="size-4" /> bis {{ room.capacity }} Personen
                        </p>
                        <p v-if="room.club" class="flex items-center gap-2 text-muted-foreground">
                            <Landmark class="size-4" />
                            <Link v-if="room.club.url" :href="room.club.url" class="text-primary hover:underline">{{ room.club.name }}</Link>
                            <span v-else>{{ room.club.name }}</span>
                        </p>
                        <p v-else class="flex items-center gap-2 text-muted-foreground"><Share2 class="size-4" /> Gemeinsam genutzt</p>
                        <div v-if="room.price_per_hour || room.price_per_day" class="rounded-md bg-muted/60 p-3">
                            <p v-if="room.price_per_hour">{{ fmtMoney(room.price_per_hour) }} pro Stunde</p>
                            <p v-if="room.price_per_day">{{ fmtMoney(room.price_per_day) }} pro Tag</p>
                        </div>
                        <Button v-if="room.is_active && room.bookable_by_guests" class="w-full" as-child>
                            <Link :href="route('public.request', { room: room.id })"><CalendarPlus /> Diesen Raum anfragen</Link>
                        </Button>
                        <p v-if="!room.bookable_by_guests" class="flex items-start gap-2 rounded-md bg-muted/60 p-3 text-xs text-muted-foreground">
                            <EyeOff class="mt-0.5 size-3.5 shrink-0" /> Dieser Raum ist nicht für Gäste buchbar. Die Seite sehen nur angemeldete
                            Mitglieder.
                        </p>
                        <Button variant="outline" class="w-full" as-child>
                            <Link :href="route('home')">Zum Belegungsplan</Link>
                        </Button>
                    </CardContent>
                </Card>
            </template>
        </PublicPage>
    </PublicLayout>
</template>
