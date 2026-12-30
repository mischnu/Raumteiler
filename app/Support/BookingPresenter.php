<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\AvailabilityService;
use Illuminate\Support\Collection;

class BookingPresenter
{
    /** Standardfarbe für „Ganzes Vereinsheim“; einstellbar unter Einstellungen. */
    public const COLOR_WHOLE_HOUSE = '#7c3aed';

    /**
     * Öffentliche Darstellung: keine Namen, keine Kontaktdaten, keine IDs.
     *
     * @return array<string, mixed>
     */
    public static function public(Booking $b): array
    {
        $showTitle = $b->is_title_public && $b->status === Booking::STATUS_CONFIRMED;

        return [
            'title' => $showTitle ? $b->title : 'Belegt',
            'start' => $b->starts_at->toIso8601String(),
            'end' => $b->ends_at->toIso8601String(),
            'rooms' => self::roomNames($b),
            'room_ids' => $b->is_whole_house ? null : $b->rooms->pluck('id')->values(),
            'whole_house' => $b->is_whole_house,
            'color' => self::color($b),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function member(Booking $b, User $viewer): array
    {
        return [
            'id' => $b->id,
            'title' => $b->title,
            'description' => $b->description,
            'start' => $b->starts_at->toIso8601String(),
            'end' => $b->ends_at->toIso8601String(),
            'status' => $b->status,
            'status_reason' => $b->status_reason,
            'is_title_public' => $b->is_title_public,
            'whole_house' => $b->is_whole_house,
            'rooms' => self::roomNames($b),
            'room_ids' => $b->rooms->pluck('id')->values(),
            'color' => self::color($b),
            'series_id' => $b->series_id,
            'series_label' => $b->series?->describe(),
            'creator' => $b->creator?->name,
            'creator_club' => $b->creator?->club?->label(),
            'approvals' => self::approvals($b),
            'is_own' => $b->created_by === $viewer->id,
            'contact_name' => $b->contact_name,
            'contact_email' => $viewer->isAdmin() || $b->created_by === $viewer->id ? $b->contact_email : null,
            'contact_phone' => $viewer->isAdmin() || $b->created_by === $viewer->id ? $b->contact_phone : null,
            'attendees' => $b->attendees,
            'price' => $viewer->isAdmin() || $b->created_by === $viewer->id ? $b->price : null,
            'internal_note' => $b->internal_note,
            'from_request' => $b->booking_request_id !== null,
            'external' => $b->isExternal(),
            'guest' => $b->isExternal() && $viewer->canApprove() && $b->relationLoaded('request') && $b->request ? [
                'name' => $b->request->name,
                'organization' => $b->request->organization,
                'email' => $b->request->email,
                'phone' => $b->request->phone,
                'attendees' => $b->request->attendees,
                'message' => $b->request->message,
                'price_estimate' => $b->request->price_estimate,
                'received_at' => $b->request->created_at?->toIso8601String(),
            ] : null,
            // Vorgemerkte Gast-Anfragen blockieren nicht – Überschneidungen mit Buchungen anzeigen
            'conflicts' => $b->isExternal() && $b->isPending() && $viewer->canApprove()
                ? app(AvailabilityService::class)->conflicts($b->starts_at, $b->ends_at, $b->rooms->pluck('id')->all(), $b->is_whole_house, [$b->id])
                    ->map(fn (Booking $c) => ['title' => $c->title, 'start' => $c->starts_at->toIso8601String(), 'end' => $c->ends_at->toIso8601String()])
                    ->values()->all()
                : [],
            'can_edit' => $viewer->can('update', $b),
            'can_approve' => $viewer->can('approve', $b),
            // Zustimmung nur für den eigenen Verein möglich (Genehmiger / Admin mit Verein)
            'can_approve_club' => $viewer->can('approveForClub', $b),
            // Admin kann für alle Vereine freigeben
            'can_approve_admin' => $viewer->isAdmin() && $b->isPending(),
            'can_reject' => $viewer->can('reject', $b),
        ];
    }

    /**
     * Zustimmungsstand je Verein (nur bei vorgemerkten Buchungen relevant).
     *
     * @return list<array{club: string, color: string, approved: bool, by: string|null}>
     */
    public static function approvals(Booking $b): array
    {
        $required = $b->requiredClubIds();
        if ($required === []) {
            return [];
        }
        $clubs = self::clubs();
        $given = $b->approvals->keyBy('club_id');

        return collect($required)->map(fn (int $id) => [
            'club' => $clubs->get($id)?->label() ?? '?',
            'color' => $clubs->get($id)?->color ?? '#64748b',
            'approved' => $given->has($id) || $b->status === Booking::STATUS_CONFIRMED,
            'by' => $given->get($id)?->user?->name,
        ])->values()->all();
    }

    /** @return Collection<int, Club> */
    private static function clubs()
    {
        return Club::byId();
    }

    /**
     * @return list<string>
     */
    public static function roomNames(Booking $b): array
    {
        return $b->is_whole_house ? ['Ganzes Vereinsheim'] : $b->rooms->pluck('name')->values()->all();
    }

    public static function wholeHouseColor(): string
    {
        $color = Setting::get('whole_house_color');

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : self::COLOR_WHOLE_HOUSE;
    }

    public static function color(Booking $b): string
    {
        if ($b->is_whole_house) {
            return self::wholeHouseColor();
        }

        return $b->rooms->first()?->color ?? '#64748b';
    }

    /**
     * Alle aktiven Räume für den Mitgliederbereich. Mit $viewer wird markiert, welche Räume
     * dieses Mitglied einzeln buchen darf („Für andere Vereine buchbar“).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function rooms(bool $withPrices = true, ?User $viewer = null): Collection
    {
        return Room::query()->active()->ordered()->with(['club', 'page'])->get()
            ->map(fn (Room $r) => self::room($r, $withPrices) + ['bookable' => $viewer ? $r->isBookableBy($viewer) : true]);
    }

    /**
     * Räume für die öffentlichen Seiten und Gast-Anfragen: nur „Für Gäste buchbar“.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function publicRooms(bool $withPrices = true): Collection
    {
        return Room::query()->active()->guestBookable()->ordered()->with(['club', 'page'])->get()
            ->map(fn (Room $r) => self::room($r, $withPrices));
    }

    /**
     * @return array<string, mixed>
     */
    private static function room(Room $r, bool $withPrices): array
    {
        return [
            'id' => $r->id,
            'url' => $r->page?->is_published ? $r->page->url() : null,
            'club' => $r->club?->label(),
            'name' => $r->name,
            'description' => $r->description,
            'capacity' => $r->capacity,
            'color' => $r->color,
            'price_per_hour' => $withPrices ? $r->price_per_hour : null,
            'price_per_day' => $withPrices ? $r->price_per_day : null,
        ];
    }
}
