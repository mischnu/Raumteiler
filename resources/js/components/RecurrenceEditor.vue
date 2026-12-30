<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';
import { computed, watch } from 'vue';

export type Recurrence = {
    frequency: 'none' | 'daily' | 'weekly' | 'monthly';
    interval: number;
    weekdays: number[];
    monthly_mode: 'day_of_month' | 'nth_weekday';
    end_mode: 'until' | 'count';
    ends_on: string;
    occurrences: number | null;
};

const props = defineProps<{ startDate: string; errors?: Record<string, string | undefined> }>();
const model = defineModel<Recurrence>({ required: true });

const days = [
    { v: 1, l: 'Mo' },
    { v: 2, l: 'Di' },
    { v: 3, l: 'Mi' },
    { v: 4, l: 'Do' },
    { v: 5, l: 'Fr' },
    { v: 6, l: 'Sa' },
    { v: 7, l: 'So' },
];

const start = computed(() => (props.startDate ? new Date(props.startDate + 'T12:00:00') : new Date()));
const isoWeekday = computed(() => ((start.value.getDay() + 6) % 7) + 1);
const weekdayName = computed(() => start.value.toLocaleDateString('de-DE', { weekday: 'long' }));
const nthLabel = computed(() => {
    const d = start.value.getDate();
    const n = Math.ceil(d / 7);
    const next = new Date(start.value);
    next.setDate(d + 7);
    const isLast = next.getMonth() !== start.value.getMonth();
    if (isLast && n >= 4) return `am letzten ${weekdayName.value}`;
    return `am ${n}. ${weekdayName.value}`;
});

const unit = computed(
    () =>
        ({
            daily: model.value.interval === 1 ? 'Tag' : 'Tage',
            weekly: model.value.interval === 1 ? 'Woche' : 'Wochen',
            monthly: model.value.interval === 1 ? 'Monat' : 'Monate',
            none: '',
        })[model.value.frequency],
);

watch(
    () => [model.value.frequency, props.startDate],
    () => {
        if (model.value.frequency === 'weekly' && model.value.weekdays.length === 0) {
            model.value.weekdays = [isoWeekday.value];
        }
        if (model.value.frequency !== 'none' && !model.value.ends_on && model.value.end_mode === 'until') {
            const d = new Date(start.value);
            d.setMonth(d.getMonth() + 3);
            model.value.ends_on = d.toISOString().slice(0, 10);
        }
    },
    { immediate: true },
);

function toggleDay(v: number) {
    const set = new Set(model.value.weekdays);
    if (set.has(v)) set.delete(v);
    else set.add(v);
    model.value.weekdays = [...set].sort();
}
</script>

<template>
    <div class="space-y-4">
        <div class="grid gap-2">
            <Label for="frequency">Wiederholung</Label>
            <NativeSelect id="frequency" v-model="model.frequency">
                <option value="none">Einmaliger Termin</option>
                <option value="daily">Täglich</option>
                <option value="weekly">Wöchentlich</option>
                <option value="monthly">Monatlich</option>
            </NativeSelect>
        </div>

        <template v-if="model.frequency !== 'none'">
            <div class="flex items-center gap-2 text-sm">
                <span>Alle</span>
                <Input v-model.number="model.interval" type="number" min="1" max="52" class="w-20" aria-label="Intervall" />
                <span>{{ unit }}</span>
            </div>

            <div v-if="model.frequency === 'weekly'" class="grid gap-2">
                <Label>An diesen Tagen</Label>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="d in days"
                        :key="d.v"
                        type="button"
                        :aria-pressed="model.weekdays.includes(d.v)"
                        :class="
                            cn(
                                'size-10 rounded-full border text-sm font-medium transition',
                                model.weekdays.includes(d.v) ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent',
                            )
                        "
                        @click="toggleDay(d.v)"
                    >
                        {{ d.l }}
                    </button>
                </div>
            </div>

            <div v-if="model.frequency === 'monthly'" class="grid gap-2">
                <Label for="monthly_mode">Monatlich</Label>
                <NativeSelect id="monthly_mode" v-model="model.monthly_mode">
                    <option value="day_of_month">am {{ start.getDate() }}. des Monats</option>
                    <option value="nth_weekday">{{ nthLabel }} des Monats</option>
                </NativeSelect>
            </div>

            <div class="grid gap-2">
                <Label>Endet</Label>
                <div class="grid gap-2 xl:grid-cols-2">
                    <label class="flex items-center gap-2 rounded-md border p-2 text-sm">
                        <input v-model="model.end_mode" type="radio" value="until" class="accent-[hsl(var(--primary))]" />
                        <span class="shrink-0">am</span>
                        <Input
                            v-model="model.ends_on"
                            type="date"
                            :disabled="model.end_mode !== 'until'"
                            class="h-8"
                            aria-label="Enddatum der Serie"
                        />
                    </label>
                    <label class="flex items-center gap-2 rounded-md border p-2 text-sm">
                        <input v-model="model.end_mode" type="radio" value="count" class="accent-[hsl(var(--primary))]" />
                        <span class="shrink-0">nach</span>
                        <Input
                            v-model.number="model.occurrences"
                            type="number"
                            min="2"
                            max="400"
                            :disabled="model.end_mode !== 'count'"
                            class="h-8 w-20"
                            aria-label="Anzahl Termine"
                        />
                        <span class="shrink-0">Terminen</span>
                    </label>
                </div>
                <p v-if="errors?.['recurrence.ends_on'] || errors?.['recurrence.occurrences']" class="text-sm text-red-600 dark:text-red-500">
                    {{ errors?.['recurrence.ends_on'] || errors?.['recurrence.occurrences'] }}
                </p>
            </div>
        </template>
    </div>
</template>
