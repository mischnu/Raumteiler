<?php

namespace App\Notifications;

use App\Mail\MailTemplates;
use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    use Queueable;

    public const ROLE_LABELS = ['admin' => 'Admin', 'approver' => 'Genehmiger', 'member' => 'Mitglied'];

    public function __construct(public Invitation $invitation, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invitation;

        return MailTemplates::message('invitation', [
            'name' => (string) str($i->name)->before(' '),
            'rolle' => self::ROLE_LABELS[$i->role] ?? $i->role,
            'verein' => $i->club?->name ?? '',
            'gueltig_bis' => $i->expires_at->format('d.m.Y, H:i'),
        ], route('invitation.show', $this->token));
    }
}
