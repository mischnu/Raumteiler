<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An Genehmiger/Admins: Buchung wartet auf Freigabe. */
class BookingAwaitingApprovalNotification extends Notification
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

        return MailTemplates::message('approval_required', $this->bookingValues($b, $this->count) + [
            'empfaenger' => $this->firstName($notifiable),
            'ersteller' => $b->creator?->name ?? 'Jemand',
            'verein' => $b->creator?->club?->label() ?? '',
        ], route('approvals.index'));
    }
}
