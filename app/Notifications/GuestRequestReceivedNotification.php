<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\BookingRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An Anfragende: Eingangsbestätigung. */
class GuestRequestReceivedNotification extends Notification
{
    use Concerns, Queueable;

    public function __construct(public BookingRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplates::message('request_received', $this->requestValues($this->request) + [
            'richtpreis' => $this->money($this->request->price_estimate),
        ]);
    }
}
