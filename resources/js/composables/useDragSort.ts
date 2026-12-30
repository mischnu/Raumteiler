import { router } from '@inertiajs/vue3';
import { ref, watch, type Ref } from 'vue';

/**
 * Sortieren per Drag & Drop (HTML5, ohne Bibliothek) plus Pfeil-Buttons
 * für Touch-Geräte. Die neue Reihenfolge wird sofort gespeichert.
 */
export function useDragSort<T extends { id: number }>(source: Ref<T[]> | (() => T[]), saveUrl: () => string) {
    const read = () => (typeof source === 'function' ? source() : source.value);
    const items = ref<T[]>([...read()]) as Ref<T[]>;
    const dragging = ref<number | null>(null);
    const saving = ref(false);

    watch(read, (v) => (items.value = [...v]));

    const order = () => items.value.map((i) => i.id);

    function save(before: number[]) {
        if (before.join() === order().join()) return;
        saving.value = true;
        router.put(saveUrl(), { ids: order() }, { preserveScroll: true, onFinish: () => (saving.value = false) });
    }

    let before: number[] = [];

    function onDragStart(e: DragEvent, id: number) {
        dragging.value = id;
        before = order();
        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(id));
        }
    }

    function onDragEnter(id: number) {
        if (dragging.value === null || dragging.value === id) return;
        const from = items.value.findIndex((i) => i.id === dragging.value);
        const to = items.value.findIndex((i) => i.id === id);
        const list = [...items.value];
        const [moved] = list.splice(from, 1);
        list.splice(to, 0, moved);
        items.value = list;
    }

    function onDragEnd() {
        if (dragging.value === null) return;
        dragging.value = null;
        save(before);
    }

    function move(id: number, step: number) {
        const from = items.value.findIndex((i) => i.id === id);
        const to = from + step;
        if (to < 0 || to >= items.value.length) return;
        const prev = order();
        const list = [...items.value];
        [list[from], list[to]] = [list[to], list[from]];
        items.value = list;
        save(prev);
    }

    /** Attribute für ein sortierbares Element */
    const handlers = (id: number) => ({
        draggable: true,
        onDragstart: (e: DragEvent) => onDragStart(e, id),
        onDragenter: () => onDragEnter(id),
        onDragover: (e: DragEvent) => e.preventDefault(),
        onDrop: (e: DragEvent) => e.preventDefault(),
        onDragend: onDragEnd,
    });

    return { items, dragging, saving, handlers, move };
}
