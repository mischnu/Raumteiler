<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An Ersteller:in: Buchung bestätigt, abgelehnt oder storniert. */
class BookingStatusNotification extends Notification
{
    use Concerns, Queueable;

    public function __construct(public Booking $booking, public int $count = 0) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $key = match ($b->status) {
            Booking::STATUS_REJECTED => 'booking_rejected',
            Booking::STATUS_CANCELLED => 'booking_cancelled',
            default => 'booking_confirmed',
        };

        return MailTemplates::message($key, $this->bookingValues($b, $this->count) + [
            'name' => $this->firstName($notifiable),
            'begruendung' => $b->status_reason ?? '',
        ], route('calendar', ['date' => $b->starts_at->toDateString()]));
    }
}
