const tz = undefined; // Browser-Zeitzone

export const fmtDate = (iso: string) =>
    new Date(iso).toLocaleDateString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', timeZone: tz });

export const fmtTime = (iso: string) => new Date(iso).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit', timeZone: tz });

export const fmtDateTime = (iso: string) => `${fmtDate(iso)}, ${fmtTime(iso)}`;

export function fmtPeriod(start: string, end: string): string {
    const s = new Date(start);
    const e = new Date(end);
    if (s.toDateString() === e.toDateString()) {
        return `${fmtDate(start)}, ${fmtTime(start)} – ${fmtTime(end)} Uhr`;
    }
    return `${fmtDateTime(start)} – ${fmtDateTime(end)} Uhr`;
}

export const fmtMoney = (value: string | number | null | undefined) =>
    value === null || value === undefined || value === '' ? '–' : Number(value).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });

export const fmtRelative = (iso: string | null) => {
    if (!iso) return 'nie';
    const diff = (Date.now() - new Date(iso).getTime()) / 1000;
    const rtf = new Intl.RelativeTimeFormat('de', { numeric: 'auto' });
    if (diff < 3600) return rtf.format(-Math.round(diff / 60), 'minute');
    if (diff < 86400) return rtf.format(-Math.round(diff / 3600), 'hour');
    return rtf.format(-Math.round(diff / 86400), 'day');
};

/** YYYY-MM-DD in lokaler Zeit */
export function isoDate(d: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

export function hhmm(d: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export const statusLabels: Record<string, string> = {
    pending: 'Wartet auf Freigabe',
    confirmed: 'Bestätigt',
    rejected: 'Abgelehnt',
    cancelled: 'Storniert',
    new: 'Offen',
    accepted: 'Angenommen',
    declined: 'Abgelehnt',
};
