<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * The app is in demo mode while demo data is loaded (see DemoDataService). It then shows a
 * badge and only sends e-mails to registered users and to addresses of its own domain.
 * Invitations are the exception: an admin sends them on purpose to a specific person.
 */
class DemoMode
{
    public static function active(): bool
    {
        foreach ([Booking::class, User::class, Room::class, Club::class] as $model) {
            if ($model::query()->where('is_demo', true)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Listener for every outgoing e-mail: removes recipients that are not allowed in demo mode.
     * Returning false cancels the e-mail.
     */
    public static function filterMail(MessageSending $event): ?bool
    {
        // MailChannel adds the class name of the notification
        $isInvitation = ($event->data['__laravel_notification'] ?? null) === InvitationNotification::class;
        if ($isInvitation || ! self::active()) {
            return null;
        }

        $message = $event->message;
        $known = fn (array $addresses) => array_values(array_filter($addresses, fn (Address $a) => self::isKnown($a->getAddress())));
        $to = $known($message->getTo());
        $cc = $known($message->getCc());
        $bcc = $known($message->getBcc());

        if ([...$to, ...$cc, ...$bcc] === []) {
            Log::info('Demo mode: e-mail to an external address suppressed.');

            return false;
        }

        $message->to(...$to)->cc(...$cc)->bcc(...$bcc);

        return null;
    }

    private static function isKnown(string $address): bool
    {
        $address = mb_strtolower(trim($address));

        return in_array(substr((string) strrchr($address, '@'), 1), self::ownDomains(), true)
            || User::query()->whereRaw('lower(email) = ?', [$address])->where('is_demo', false)->exists();
    }

    /**
     * The host the app runs on and the domain of its sender address if the host belongs to it:
     * raumteiler.example.org sending as app@example.org covers both. A sender at a mail
     * provider such as gmail.com does not count.
     *
     * @return list<string>
     */
    private static function ownDomains(): array
    {
        $host = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $sender = mb_strtolower(substr((string) strrchr((string) config('mail.from.address'), '@'), 1));

        return array_values(array_filter([
            $host,
            $sender !== '' && str_ends_with($host, '.'.$sender) ? $sender : '',
        ]));
    }
}
