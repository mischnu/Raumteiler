<script setup lang="ts">
import { isoDate } from '@/lib/format';
import { http } from '@/lib/http';
import type {
    CalendarOptions,
    DateSelectArg,
    DayCellContentArg,
    DayHeaderContentArg,
    EventClickArg,
    EventContentArg,
    EventInput,
} from '@fullcalendar/core';
import deLocale from '@fullcalendar/core/locales/de';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import timeGridPlugin from '@fullcalendar/timegrid';
import FullCalendar from '@fullcalendar/vue3';
import { computed, ref, watch } from 'vue';

interface CalendarItem {
    title: string;
    start: string;
    end: string;
    color: string;
    rooms: string[];
    room_ids: number[] | null;
    whole_house: boolean;
    status?: string;
    id?: number;
    [key: string]: unknown;
}

const props = withDefaults(
    defineProps<{
        url: string;
        roomFilter?: number[];
        selectable?: boolean;
        initialDate?: string;
        includeInactive?: boolean;
    }>(),
    { roomFilter: () => [], selectable: false, includeInactive: false },
);

const emit = defineEmits<{
    (e: 'select', payload: { start: Date; end: Date; allDay: boolean }): void;
    (e: 'eventClick', payload: CalendarItem): void;
}>();

const calendar = ref<InstanceType<typeof FullCalendar> | null>(null);
const loading = ref(false);
const isMobile = window.matchMedia('(max-width: 767px)').matches;

function visible(item: CalendarItem): boolean {
    if (!props.roomFilter.length || item.whole_house) return true;
    return (item.room_ids ?? []).some((id) => props.roomFilter.includes(id));
}

// ---------- Feiertage & Schulferien (Einstellungen → Feiertage) ----------
interface HolidayItem {
    date: string;
    end: string;
    name: string;
    type: 'public' | 'school';
}
type DayInfo = { public?: string; school?: string };
const holidays = ref<Record<string, DayInfo>>({});

async function loadHolidays(start: string, end: string): Promise<HolidayItem[]> {
    try {
        const items = await http<HolidayItem[]>(`${route('public.holidays')}?${new URLSearchParams({ start, end })}`);
        const map: Record<string, DayInfo> = {};
        for (const h of items) {
            // Zeiträume (Schulferien) tageweise eintragen; end ist inklusiv
            for (let d = new Date(h.date + 'T12:00:00'); isoDate(d) <= h.end; d.setDate(d.getDate() + 1)) {
                const key = isoDate(d);
                const existing = map[key]?.[h.type];
                map[key] = {
                    ...map[key],
                    [h.type]: existing && !existing.split(', ').includes(h.name) ? `${existing}, ${h.name}` : (existing ?? h.name),
                };
            }
        }
        holidays.value = map;
        return items;
    } catch {
        holidays.value = {};
        return [];
    }
}

let lastWasList: boolean | null = null;
const isListView = () => calendar.value?.getApi().view.type.startsWith('list') ?? false;

async function fetchEvents(info: { startStr: string; endStr: string }, success: (events: EventInput[]) => void, failure: (e: Error) => void) {
    try {
        const params = new URLSearchParams({ start: info.startStr, end: info.endStr });
        if (props.includeInactive) params.set('include_inactive', '1');
        const [items, holidayItems] = await Promise.all([http<CalendarItem[]>(`${props.url}?${params}`), loadHolidays(info.startStr, info.endStr)]);

        // In der Listenansicht erscheinen Feiertage als eigene Zeilen
        const holidayEvents: EventInput[] = isListView()
            ? holidayItems.map((h) => {
                  const end = new Date(h.end + 'T12:00:00');
                  end.setDate(end.getDate() + 1);
                  return {
                      title: h.type === 'public' ? `Feiertag: ${h.name}` : `Schulferien: ${h.name}`,
                      start: h.date,
                      end: isoDate(end),
                      allDay: true,
                      classNames: [h.type === 'public' ? 'is-holiday-event' : 'is-school-event'],
                      extendedProps: { holiday: true },
                  };
              })
            : [];

        success([
            ...holidayEvents,
            ...items.filter(visible).map((item) => ({
                id: item.id ? String(item.id) : undefined,
                title: item.title,
                start: item.start,
                end: item.end,
                backgroundColor: item.color,
                borderColor: item.color,
                classNames: [
                    item.status === 'pending' ? 'is-pending' : '',
                    item.external ? 'is-external' : '',
                    ['cancelled', 'rejected'].includes(item.status ?? '') ? 'is-inactive' : '',
                ].filter(Boolean),
                extendedProps: item,
            })),
        ]);
    } catch (e) {
        failure(e as Error);
    }
}

function renderContent(arg: EventContentArg) {
    const item = arg.event.extendedProps as CalendarItem;
    if (item.holiday) return { domNodes: [document.createTextNode(arg.event.title)] };
    const wrap = document.createElement('div');
    wrap.className = 'overflow-hidden leading-tight';
    const title = document.createElement('div');
    title.className = 'truncate font-medium';
    title.textContent = (arg.timeText ? arg.timeText + ' ' : '') + (item.external ? 'Extern: ' : '') + arg.event.title;
    wrap.appendChild(title);
    if (arg.view.type !== 'dayGridMonth' && item.rooms?.length) {
        const rooms = document.createElement('div');
        rooms.className = 'truncate text-[0.7rem] opacity-90';
        rooms.textContent = item.rooms.join(', ');
        wrap.appendChild(rooms);
    }
    return { domNodes: [wrap] };
}

/**
 * Deutscher Titel für Zeiträume, z. B. „2. – 8. Nov. 2026“,
 * „30. Nov. – 6. Dez. 2026“ oder „28. Dez. 2026 – 3. Jan. 2027“.
 * (FullCalendar lässt beim zusammengefassten Starttag sonst den Punkt weg.)
 */
type TitleDate = { year: number; month: number; day: number };
// Feste Kürzel nach Duden (Intl liefert je nach Browser „Nov“ oder „Nov.“)
const MONTHS = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.'];
const monthShort = (d: TitleDate) => MONTHS[d.month];

function rangeTitle(arg: { start: TitleDate; end?: TitleDate }): string {
    const s = arg.start;
    const e = arg.end ?? s;
    const full = (d: TitleDate) => `${d.day}. ${monthShort(d)} ${d.year}`;

    if (s.year === e.year && s.month === e.month && s.day === e.day) return full(s);
    if (s.year !== e.year) return `${full(s)} – ${full(e)}`;
    if (s.month !== e.month) return `${s.day}. ${monthShort(s)} – ${full(e)}`;
    return `${s.day}. – ${full(e)}`;
}

/**
 * Beschriftung eines Tages. Feiertage immer; Schulferien nur am ersten Ferientag
 * bzw. am Wochenanfang, damit die Monatsansicht nicht überladen wirkt.
 */
function holidayLabel(info: DayInfo | undefined, previous?: DayInfo, weekStart = true): HTMLElement | null {
    if (!info?.public && !info?.school) return null;
    if (!info.public && previous?.school === info.school && !weekStart) return null;
    const el = document.createElement('div');
    el.className = info.public ? 'fc-holiday-label is-public' : 'fc-holiday-label is-school';
    el.textContent = info.public ?? info.school ?? '';
    el.title = [info.public && `Feiertag: ${info.public}`, info.school && `Schulferien: ${info.school}`].filter(Boolean).join(' · ');
    return el;
}

const options = computed<CalendarOptions>(() => {
    const days = holidays.value;
    const info = (d: Date) => days[isoDate(d)];

    return {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
        locale: deLocale,
        initialView: isMobile ? 'listWeek' : 'timeGridWeek',
        initialDate: props.initialDate,
        headerToolbar: isMobile
            ? { left: 'prev,next today', center: 'title', right: 'listWeek,timeGridDay,dayGridMonth' }
            : { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listMonth' },
        buttonText: { listWeek: 'Liste', listMonth: 'Liste' },
        views: {
            timeGridWeek: { titleFormat: rangeTitle },
            listWeek: { titleFormat: rangeTitle },
        },
        firstDay: 1,
        nowIndicator: true,
        // Überschneidende Termine gleich breit nebeneinander statt überlappend
        slotEventOverlap: false,
        slotMinTime: '06:00:00',
        slotMaxTime: '24:00:00',
        scrollTime: '08:00:00',
        allDaySlot: false,
        height: 'auto',
        expandRows: true,
        dayMaxEvents: 3,
        selectable: props.selectable,
        selectMirror: true,
        unselectAuto: true,
        longPressDelay: 300,
        selectMinDistance: 5,
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        noEventsText: 'Keine Belegungen in diesem Zeitraum',
        events: fetchEvents,
        eventContent: renderContent,
        loading: (state: boolean) => (loading.value = state),
        select: (arg: DateSelectArg) => emit('select', { start: arg.start, end: arg.end, allDay: arg.allDay }),
        dateClick: undefined,
        eventClick: (arg: EventClickArg) => {
            arg.jsEvent.preventDefault();
            if (arg.event.extendedProps.holiday) return;
            emit('eventClick', arg.event.extendedProps as CalendarItem);
        },
        // Beim Wechsel zwischen Liste und Kalender neu laden (Feiertage erscheinen nur in der Liste als Zeilen)
        viewDidMount: (arg: { view: { type: string } }) => {
            const list = arg.view.type.startsWith('list');
            if (lastWasList !== null && lastWasList !== list) calendar.value?.getApi().refetchEvents();
            lastWasList = list;
        },
        // Feiertage/Schulferien: Tag einfärben und Namen anzeigen
        dayCellClassNames: (arg: { date: Date }) => {
            const i = info(arg.date);
            return [i?.public ? 'is-holiday' : '', i?.school ? 'is-school-holiday' : ''].filter(Boolean);
        },
        dayHeaderClassNames: (arg: { date: Date }) => (info(arg.date)?.public ? ['is-holiday'] : []),
        dayHeaderContent: (arg: DayHeaderContentArg) => {
            const label = arg.view.type.startsWith('timeGrid') ? holidayLabel(info(arg.date)) : null;
            if (!label) return arg.text;
            const wrap = document.createElement('div');
            wrap.append(document.createTextNode(arg.text), label);
            return { domNodes: [wrap] };
        },
        dayCellContent: (arg: DayCellContentArg) => {
            const prev = new Date(arg.date);
            prev.setDate(prev.getDate() - 1);
            const label = arg.view.type === 'dayGridMonth' ? holidayLabel(info(arg.date), info(prev), arg.date.getDay() === 1) : null;
            if (!label) return arg.dayNumberText;
            const wrap = document.createElement('div');
            wrap.className = 'flex w-full items-start justify-between gap-1';
            wrap.append(label, document.createTextNode(arg.dayNumberText));
            return { domNodes: [wrap] };
        },
    };
});

const hasPublic = computed(() => Object.values(holidays.value).some((d) => d.public));
const hasSchool = computed(() => Object.values(holidays.value).some((d) => d.school));

function refetch() {
    calendar.value?.getApi().refetchEvents();
}

watch(() => [props.roomFilter, props.includeInactive], refetch, { deep: true });

defineExpose({ refetch });
</script>

<template>
    <div class="relative">
        <div v-if="loading" class="absolute right-2 top-14 z-10 text-xs text-muted-foreground">Lädt …</div>
        <FullCalendar ref="calendar" :options="options" />
        <div v-if="hasPublic || hasSchool" class="mt-2 flex flex-wrap gap-4 text-xs text-muted-foreground">
            <span v-if="hasPublic" class="flex items-center gap-1.5"><span class="fc-legend is-holiday size-3 rounded-sm" /> Feiertag</span>
            <span v-if="hasSchool" class="flex items-center gap-1.5"><span class="fc-legend is-school-holiday size-3 rounded-sm" /> Schulferien</span>
        </div>
    </div>
</template>
