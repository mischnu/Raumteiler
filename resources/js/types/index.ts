import type { LucideIcon } from 'lucide-vue-next';

export interface Auth {
    user: User | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
    badge?: number;
}

export interface SharedData {
    [key: string]: unknown;
    name: string;
    houseName: string;
    wholeHouseColor: string;
    /** Mit nur einem Verein entfällt die Unterscheidung „für meinen Verein / als Admin für alle“. */
    severalClubs: boolean;
    /** Demo-Daten sind geladen (App\Support\DemoMode). */
    demoMode: boolean;
    /** Updates per Klick (App\Installation\Updates); null = hier nicht möglich oder kein Admin. */
    updates: { available: string | null } | null;
    menuPages: { title: string; url: string }[];
    auth: Auth;
    counts: { pendingApprovals: number } | null;
    flash: { success?: string | null; status?: string | null };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'approver' | 'member';
    is_admin: boolean;
    can_approve: boolean;
    club: string | null;
    avatar?: string;
    email_verified_at: string | null;
}

export interface Room {
    id: number;
    url?: string | null;
    club?: string | null;
    name: string;
    description?: string | null;
    capacity?: number | null;
    color: string;
    price_per_hour?: string | null;
    price_per_day?: string | null;
    /** false = Vereinsraum, den das angemeldete Mitglied nicht einzeln buchen darf */
    bookable?: boolean;
}

export type BookingStatus = 'pending' | 'confirmed' | 'rejected' | 'cancelled';

export interface Booking {
    id: number;
    title: string;
    description: string | null;
    start: string;
    end: string;
    status: BookingStatus;
    status_reason: string | null;
    is_title_public: boolean;
    whole_house: boolean;
    rooms: string[];
    room_ids: number[];
    color: string;
    series_id: number | null;
    series_label: string | null;
    creator: string | null;
    creator_club: string | null;
    approvals: { club: string; color: string; approved: boolean; by: string | null }[];
    is_own: boolean;
    contact_name: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    attendees: number | null;
    price: string | null;
    internal_note: string | null;
    from_request: boolean;
    external: boolean;
    guest: {
        name: string;
        organization: string | null;
        email: string;
        phone: string | null;
        attendees: number | null;
        message: string | null;
        price_estimate: string | null;
        received_at: string | null;
    } | null;
    conflicts: { title: string; start: string; end: string }[];
    can_edit: boolean;
    can_approve: boolean;
    can_approve_club: boolean;
    can_approve_admin: boolean;
    can_reject: boolean;
}

export interface PublicEvent {
    title: string;
    start: string;
    end: string;
    rooms: string[];
    room_ids: number[] | null;
    whole_house: boolean;
    color: string;
}

export interface MediaItem {
    id: number;
    url: string;
    thumb: string;
    width: number;
    height: number;
    name: string;
    used?: number;
    size?: number;
}

export type RenderedBlock =
    | { type: 'text'; html: string }
    | { type: 'image'; image: MediaItem; caption: string | null }
    | { type: 'gallery'; images: MediaItem[]; caption: string | null };

export interface RenderedPage {
    id: number;
    type: 'home' | 'room' | 'club' | 'custom';
    title: string;
    intro: string | null;
    cover: MediaItem | null;
    blocks: RenderedBlock[];
    is_published: boolean;
    url: string;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

export type BreadcrumbItemType = BreadcrumbItem;
