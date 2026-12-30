<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\Invitation;
use App\Models\Setting;
use Illuminate\Console\Command;

/**
 * DSGVO: löscht bzw. anonymisiert personenbezogene Daten nach Ablauf der Frist.
 */
class PruneData extends Command
{
    protected $signature = 'raumteiler:prune';

    protected $description = 'Anonymisiert alte Anfragen, entfernt Kontaktdaten vergangener Buchungen und abgelaufene Einladungen';

    public function handle(): int
    {
        $days = (int) Setting::get('request_retention_days', '180');
        $cutoff = now()->subDays($days);

        // Der Stand einer Gast-Anfrage ergibt sich aus ihrer Buchung. Nie beantwortete
        // (noch vorgemerkte) Anfragen werden schon 30 Tage nach dem Termin anonymisiert.
        $unanswered = fn ($b) => $b->where('status', Booking::STATUS_PENDING);
        $requests = BookingRequest::query()
            ->whereNull('anonymized_at')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereDoesntHave('booking', $unanswered)->where('ends_at', '<', $cutoff))
                ->orWhere(fn ($w) => $w->whereHas('booking', $unanswered)->where('ends_at', '<', now()->subDays(30))))
            ->get();
        $requests->each->anonymize();

        $bookings = Booking::query()
            ->where('ends_at', '<', $cutoff)
            ->where(fn ($q) => $q->whereNotNull('contact_email')->orWhereNotNull('contact_phone'))
            ->update(['contact_email' => null, 'contact_phone' => null, 'contact_name' => 'gelöscht']);

        $invitations = Invitation::query()->whereNull('accepted_at')->where('expires_at', '<', now()->subDays(30))->delete();

        $logs = ActivityLog::query()->where('created_at', '<', now()->subYears(2))->delete();

        $this->info("Anfragen anonymisiert: {$requests->count()}, Buchungskontakte bereinigt: {$bookings}, Einladungen gelöscht: {$invitations}, Protokolleinträge gelöscht: {$logs}");

        return self::SUCCESS;
    }
}
