<script setup lang="ts">
import { useWholeHouseColor } from '@/composables/useWholeHouseColor';
import { cn } from '@/lib/utils';
import type { Room } from '@/types';
import { Check, Home, Lock, Users } from 'lucide-vue-next';

defineProps<{ rooms: Room[]; showPrices?: boolean }>();
const { color: houseColor, tint } = useWholeHouseColor();
const roomIds = defineModel<number[]>('roomIds', { required: true });
const wholeHouse = defineModel<boolean>('wholeHouse', { required: true });

// Gesperrt: Vereinsraum, der nicht für andere Vereine buchbar ist. Bereits gewählte Räume
// (bestehende Buchung) bleiben abwählbar.
const locked = (room: Room) => room.bookable === false && !roomIds.value.includes(room.id);

function toggle(id: number) {
    if (wholeHouse.value) return;
    roomIds.value = roomIds.value.includes(id) ? roomIds.value.filter((r) => r !== id) : [...roomIds.value, id];
}

function toggleWholeHouse() {
    wholeHouse.value = !wholeHouse.value;
    if (wholeHouse.value) roomIds.value = [];
}

const price = (r: Room) =>
    [
        r.price_per_hour ? `${Number(r.price_per_hour).toLocaleString('de-DE')} €/h` : null,
        r.price_per_day ? `${Number(r.price_per_day).toLocaleString('de-DE')} €/Tag` : null,
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <div class="grid gap-2 sm:grid-cols-2">
        <button
            type="button"
            :aria-pressed="wholeHouse"
            :class="cn('flex items-center gap-3 rounded-lg border p-3 text-left transition sm:col-span-2', !wholeHouse && 'hover:bg-accent')"
            :style="wholeHouse ? { borderColor: houseColor, backgroundColor: tint(0.1), boxShadow: `0 0 0 1px ${houseColor}` } : undefined"
            @click="toggleWholeHouse"
        >
            <span class="flex size-9 items-center justify-center rounded-md text-white" :style="{ backgroundColor: houseColor }"
                ><Home class="size-5"
            /></span>
            <span class="flex-1">
                <span class="block font-medium">Ganzes Vereinsheim</span>
                <span class="block text-xs text-muted-foreground">Belegt alle Räume</span>
            </span>
            <Check v-if="wholeHouse" class="size-5" :style="{ color: houseColor }" />
        </button>

        <button
            v-for="room in rooms"
            :key="room.id"
            type="button"
            :aria-pressed="roomIds.includes(room.id)"
            :disabled="wholeHouse || locked(room)"
            :title="locked(room) ? `Nur für Mitglieder des Vereins „${room.club}“ buchbar` : undefined"
            :class="
                cn(
                    'flex items-center gap-3 rounded-lg border p-3 text-left transition disabled:cursor-not-allowed disabled:opacity-50',
                    roomIds.includes(room.id) ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-accent',
                )
            "
            @click="toggle(room.id)"
        >
            <span class="size-3 shrink-0 rounded-full" :style="{ backgroundColor: room.color }" />
            <span class="min-w-0 flex-1">
                <span class="block truncate font-medium">{{ room.name }}</span>
                <span class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                    <span>{{ room.club ?? 'gemeinsam genutzt' }}</span>
                    <span v-if="locked(room)" class="inline-flex items-center gap-1"><Lock class="size-3" />nur für {{ room.club }}</span>
                    <span v-if="room.capacity" class="inline-flex items-center gap-1"><Users class="size-3" />{{ room.capacity }}</span>
                    <span v-if="showPrices && price(room)">{{ price(room) }}</span>
                </span>
            </span>
            <Check v-if="roomIds.includes(room.id) || (wholeHouse && !locked(room))" class="size-5 text-primary" />
        </button>
    </div>
</template>
