<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\BookingRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An Anfragende: Zusage (Belegung bestätigt) oder Absage. */
class GuestRequestAnsweredNotification extends Notification
{
    use Concerns, Queueable;

    public function __construct(public BookingRequest $request, public bool $accepted, public ?string $message = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;
        $values = $this->requestValues($r) + ['nachricht' => $this->message ?? ''];

        if ($this->accepted) {
            return MailTemplates::message('request_accepted', $values + [
                'preis' => $this->money($r->booking?->price ?? $r->price_estimate),
            ]);
        }

        return MailTemplates::message('request_declined', $values);
    }
}
