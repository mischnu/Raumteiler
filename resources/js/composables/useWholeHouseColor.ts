import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Farbe für „Ganzes Vereinsheim“ (Einstellungen), mit Varianten für Hintergründe. */
export function useWholeHouseColor() {
    const page = usePage<SharedData>();
    const color = computed(() => page.props.wholeHouseColor || '#7c3aed');

    return {
        color,
        /** Hex-Farbe mit Deckkraft (0–1), z. B. tint(0.1) für einen zarten Hintergrund */
        tint: (alpha: number) =>
            color.value +
            Math.round(alpha * 255)
                .toString(16)
                .padStart(2, '0'),
    };
}
