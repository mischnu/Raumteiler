<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\BookingRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An Genehmiger/Admins: neue externe Anfrage. */
class GuestRequestForApproversNotification extends Notification
{
    use Concerns, Queueable;

    public function __construct(public BookingRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;

        return MailTemplates::message('new_request', $this->requestValues($r) + [
            'empfaenger' => $this->firstName($notifiable),
            'organisation' => $r->organization ?? '',
            'personen' => (string) ($r->attendees ?? ''),
        ], route('approvals.index'));
    }
}
