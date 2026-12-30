<?php

namespace App\Mail;

use App\Models\MailTemplate;
use App\Models\Setting;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;

/**
 * Verzeichnis aller ausgehenden E-Mails mit Standardtexten und Platzhaltern.
 *
 * Syntax im Text:
 *  - {platzhalter}  wird durch den Wert ersetzt
 *  - {button}       eigene Zeile: Position des Buttons
 *  - **fett**       Markdown-Hervorhebung
 *  - Jede Zeile wird ein Absatz. Eine Zeile, deren Platzhalter alle leer sind, entfällt.
 */
class MailTemplates
{
    /** Platzhalter, die in jeder Vorlage verfügbar sind. */
    public const COMMON = [
        'vereinsheim' => 'Name des Vereinsheims (Einstellungen)',
        'kontakt_email' => 'Öffentliche Kontakt-E-Mail (Einstellungen)',
        'app' => 'Name der Anwendung (Raumteiler)',
    ];

    /**
     * @return array<string, array{
     *     label: string, group: string, description: string,
     *     placeholders: array<string, string>, sample: array<string, string>,
     *     subject: string, body: string, button: string|null
     * }>
     */
    public static function definitions(): array
    {
        $booking = [
            'titel' => 'Titel der Belegung',
            'zeitraum' => 'Datum und Uhrzeit',
            'raeume' => 'Gebuchte Räume',
            'weitere_termine' => 'Anzahl weiterer Termine einer Serie (leer bei Einzelterminen)',
        ];
        $bookingSample = [
            'titel' => 'Jahreshauptversammlung',
            'zeitraum' => 'Freitag, 20.11.2026, 19:00 – 22:00 Uhr',
            'raeume' => 'Saal, Küche',
            'weitere_termine' => '',
        ];
        $guest = [
            'name' => 'Name der anfragenden Person',
            'anlass' => 'Anlass der Anfrage',
            'zeitraum' => 'Gewünschtes Datum und Uhrzeit',
            'raeume' => 'Angefragte Räume',
        ];
        $guestSample = [
            'name' => 'Erika Mustermann',
            'anlass' => 'Geburtstagsfeier',
            'zeitraum' => 'Samstag, 21.11.2026, 14:00 – 22:00 Uhr',
            'raeume' => 'Saal',
        ];
        $closing = "Viele Grüße\n{vereinsheim}";

        return [
            // ---------------------------------------------------------- Gäste
            'request_received' => [
                'label' => 'Eingangsbestätigung Anfrage',
                'group' => 'Gäste',
                'description' => 'Geht an Gäste direkt nach dem Absenden des Anfrageformulars.',
                'placeholders' => $guest + ['richtpreis' => 'Berechneter Richtpreis (leer, wenn keine Preise hinterlegt)'],
                'sample' => $guestSample + ['richtpreis' => '250,00 €'],
                'subject' => 'Deine Anfrage beim {vereinsheim}',
                'body' => <<<'TXT'
                    Hallo {name},
                    vielen Dank für deine Anfrage! Wir melden uns, sobald wir sie geprüft haben.
                    **Anlass:** {anlass}
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    **Richtpreis:** {richtpreis}
                    Bitte beachte: Die Anfrage ist noch keine verbindliche Buchung.
                    TXT."\n".$closing,
                'button' => null,
            ],
            'request_accepted' => [
                'label' => 'Anfrage bestätigt',
                'group' => 'Gäste',
                'description' => 'Geht an Gäste, sobald ihre Anfrage angenommen und vollständig freigegeben ist.',
                'placeholders' => $guest + [
                    'preis' => 'Vereinbarter Preis (leer, wenn keiner)',
                    'nachricht' => 'Persönliche Nachricht beim Annehmen (optional)',
                ],
                'sample' => $guestSample + ['preis' => '220,00 €', 'nachricht' => 'Den Schlüssel bekommst du am Vortag bei Siggi.'],
                'subject' => 'Deine Buchung ist bestätigt – {vereinsheim}',
                'body' => <<<'TXT'
                    Hallo {name},
                    wir freuen uns, dir deine Buchung bestätigen zu können:
                    **Anlass:** {anlass}
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    **Preis:** {preis}
                    **Nachricht:** {nachricht}
                    Bei Fragen erreichst du uns unter {kontakt_email}.
                    TXT."\n".$closing,
                'button' => null,
            ],
            'request_declined' => [
                'label' => 'Anfrage abgelehnt',
                'group' => 'Gäste',
                'description' => 'Geht an Gäste, wenn ihre Anfrage abgelehnt oder eine bestätigte Buchung storniert wird.',
                'placeholders' => $guest + ['nachricht' => 'Begründung bzw. Nachricht (optional)'],
                'sample' => $guestSample + ['nachricht' => 'An diesem Tag findet unser Sommerfest statt.'],
                'subject' => 'Deine Anfrage beim {vereinsheim}',
                'body' => <<<'TXT'
                    Hallo {name},
                    leider können wir deine Anfrage für {zeitraum} nicht annehmen.
                    **Nachricht:** {nachricht}
                    Gerne kannst du einen anderen Termin anfragen. Bei Fragen erreichst du uns unter {kontakt_email}.
                    TXT."\n".$closing,
                'button' => null,
            ],

            // ------------------------------------------------- Genehmiger/Admins
            'new_request' => [
                'label' => 'Neue Anfrage eingegangen',
                'group' => 'Genehmiger & Admins',
                'description' => 'Geht an die Genehmiger der betroffenen Vereine, wenn ein Gast eine Anfrage stellt. Die Anfrage erscheint unter Freigaben im Abschnitt „Extern“.',
                'placeholders' => [
                    'empfaenger' => 'Vorname der empfangenden Person („zusammen“ bei Sammeladressen)',
                    'name' => 'Name der anfragenden Person',
                    'organisation' => 'Verein/Organisation der anfragenden Person (optional)',
                    'anlass' => 'Anlass',
                    'zeitraum' => 'Gewünschtes Datum und Uhrzeit',
                    'raeume' => 'Angefragte Räume',
                    'personen' => 'Personenzahl (optional)',
                ],
                'sample' => ['empfaenger' => 'Siggi', 'name' => 'Erika Mustermann', 'organisation' => 'Kegelclub Alle Neune', 'anlass' => 'Geburtstagsfeier', 'zeitraum' => 'Samstag, 21.11.2026, 14:00 – 22:00 Uhr', 'raeume' => 'Saal', 'personen' => '40'],
                'subject' => 'Neue Anfrage: {anlass}',
                'body' => <<<'TXT'
                    Hallo {empfaenger},
                    es ist eine neue Buchungsanfrage eines Gastes eingegangen. Du findest sie unter Freigaben im Abschnitt „Extern“.
                    **Von:** {name}
                    **Organisation:** {organisation}
                    **Anlass:** {anlass}
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    **Personen:** {personen}
                    {button}
                    TXT,
                'button' => 'Zu den Freigaben',
            ],
            'approval_required' => [
                'label' => 'Freigabe erforderlich',
                'group' => 'Genehmiger & Admins',
                'description' => 'Geht an Genehmiger, deren Verein einer vorgemerkten Belegung noch zustimmen muss.',
                'placeholders' => ['empfaenger' => 'Vorname der empfangenden Person („zusammen“ bei Sammeladressen)', 'ersteller' => 'Wer die Belegung eingetragen hat', 'verein' => 'Verein der eintragenden Person'] + $booking,
                'sample' => ['empfaenger' => 'Marlene', 'ersteller' => 'Maria Mütz', 'verein' => 'Musiker'] + $bookingSample,
                'subject' => 'Freigabe erforderlich: {titel}',
                'body' => <<<'TXT'
                    Hallo {empfaenger},
                    {ersteller} ({verein}) hat eine Belegung eingetragen, die deine Zustimmung braucht.
                    **Titel:** {titel}
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    Dazu gehören {weitere_termine} weitere Termine der Serie.
                    {button}
                    TXT,
                'button' => 'Zu den Freigaben',
            ],

            // ------------------------------------------------------ Mitglieder
            'booking_confirmed' => [
                'label' => 'Belegung bestätigt',
                'group' => 'Mitglieder',
                'description' => 'Geht an die Person, die eine Belegung eingetragen hat, sobald sie vollständig freigegeben ist.',
                'placeholders' => ['name' => 'Vorname der empfangenden Person'] + $booking,
                'sample' => ['name' => 'Maria'] + $bookingSample,
                'subject' => 'Belegung bestätigt: {titel}',
                'body' => <<<'TXT'
                    Hallo {name},
                    deine Belegung **{titel}** ist bestätigt.
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    Das gilt auch für {weitere_termine} weitere Termine der Serie.
                    {button}
                    TXT,
                'button' => 'Belegungsplan öffnen',
            ],
            'booking_rejected' => [
                'label' => 'Belegung abgelehnt',
                'group' => 'Mitglieder',
                'description' => 'Geht an die Person, die eine Belegung eingetragen hat, wenn ein Genehmiger oder Admin sie ablehnt.',
                'placeholders' => ['name' => 'Vorname der empfangenden Person'] + $booking + ['begruendung' => 'Begründung (optional)'],
                'sample' => ['name' => 'Maria'] + $bookingSample + ['begruendung' => 'Der Saal wird an diesem Abend renoviert.'],
                'subject' => 'Belegung abgelehnt: {titel}',
                'body' => <<<'TXT'
                    Hallo {name},
                    deine Belegung **{titel}** wurde leider abgelehnt.
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    **Begründung:** {begruendung}
                    Das betrifft auch {weitere_termine} weitere Termine der Serie.
                    {button}
                    TXT,
                'button' => 'Belegungsplan öffnen',
            ],
            'booking_cancelled' => [
                'label' => 'Belegung storniert',
                'group' => 'Mitglieder',
                'description' => 'Geht an die Person, die eine Belegung eingetragen hat, wenn jemand anderes sie storniert.',
                'placeholders' => ['name' => 'Vorname der empfangenden Person'] + $booking + ['begruendung' => 'Begründung (optional)'],
                'sample' => ['name' => 'Maria'] + $bookingSample + ['begruendung' => 'Terminänderung durch den Vorstand.'],
                'subject' => 'Belegung storniert: {titel}',
                'body' => <<<'TXT'
                    Hallo {name},
                    deine Belegung **{titel}** wurde storniert.
                    **Zeitraum:** {zeitraum}
                    **Räume:** {raeume}
                    **Begründung:** {begruendung}
                    Das betrifft auch {weitere_termine} weitere Termine der Serie.
                    {button}
                    TXT,
                'button' => 'Belegungsplan öffnen',
            ],

            // ------------------------------------------------------------ Konto
            'invitation' => [
                'label' => 'Einladung',
                'group' => 'Konto',
                'description' => 'Geht an neue Mitglieder, Genehmiger und Admins, wenn ein Admin sie einlädt.',
                'placeholders' => [
                    'name' => 'Vorname der eingeladenen Person',
                    'rolle' => 'Rolle (Mitglied, Genehmiger, Admin)',
                    'verein' => 'Verein (leer bei Admins ohne Verein)',
                    'gueltig_bis' => 'Ablaufdatum des Einladungslinks',
                ],
                'sample' => ['name' => 'Maria', 'rolle' => 'Mitglied', 'verein' => 'Musikverein Musterstadt', 'gueltig_bis' => '15.11.2026, 18:00'],
                'subject' => 'Deine Einladung zu {app}',
                'body' => <<<'TXT'
                    Hallo {name},
                    du wurdest eingeladen, die Raumbuchung im {vereinsheim} zu nutzen.
                    **Rolle:** {rolle}
                    **Verein:** {verein}
                    {button}
                    Der Link ist bis {gueltig_bis} Uhr gültig. Falls du keine Einladung erwartet hast, kannst du diese E-Mail einfach ignorieren.
                    TXT."\n".$closing,
                'button' => 'Einladung annehmen',
            ],
            'password_reset' => [
                'label' => 'Passwort zurücksetzen',
                'group' => 'Konto',
                'description' => 'Geht an Benutzer, die auf der Anmeldeseite „Passwort vergessen?“ nutzen.',
                'placeholders' => ['name' => 'Vorname', 'gueltig_minuten' => 'Gültigkeit des Links in Minuten'],
                'sample' => ['name' => 'Maria', 'gueltig_minuten' => '60'],
                'subject' => 'Passwort zurücksetzen – {app}',
                'body' => <<<'TXT'
                    Hallo {name},
                    du bekommst diese E-Mail, weil jemand für dein Konto ein neues Passwort angefordert hat.
                    {button}
                    Der Link ist {gueltig_minuten} Minuten gültig. Falls du das nicht warst, kannst du diese E-Mail ignorieren – dein Passwort bleibt unverändert.
                    TXT."\n".$closing,
                'button' => 'Neues Passwort festlegen',
            ],
            'verify_email' => [
                'label' => 'E-Mail-Adresse bestätigen',
                'group' => 'Konto',
                'description' => 'Geht an Benutzer, nachdem sie ihre E-Mail-Adresse im Profil geändert haben.',
                'placeholders' => ['name' => 'Vorname'],
                'sample' => ['name' => 'Maria'],
                'subject' => 'Bitte bestätige deine E-Mail-Adresse',
                'body' => <<<'TXT'
                    Hallo {name},
                    bitte bestätige deine neue E-Mail-Adresse, indem du auf den Button klickst.
                    {button}
                    Falls du deine Adresse nicht geändert hast, kannst du diese E-Mail ignorieren.
                    TXT."\n".$closing,
                'button' => 'E-Mail-Adresse bestätigen',
            ],
        ];
    }

    /**
     * @return array{label: string, group: string, description: string, placeholders: array<string, string>, sample: array<string, string>, subject: string, body: string, button: string|null}
     */
    public static function definition(string $key): array
    {
        return self::definitions()[$key] ?? throw new \InvalidArgumentException("Unbekannte Mail-Vorlage: {$key}");
    }

    /**
     * Aktueller Text (angepasst oder Standard).
     *
     * @return array{subject: string, body: string, button: string|null, customized: bool}
     */
    public static function current(string $key): array
    {
        $def = self::definition($key);
        $custom = Cache::driver('array')->rememberForever('mail-template-'.$key, fn () => MailTemplate::query()->find($key));

        return [
            'subject' => $custom?->subject ?? $def['subject'],
            'body' => $custom?->body ?? $def['body'],
            'button' => $custom ? $custom->button_text : $def['button'],
            'customized' => $custom !== null,
        ];
    }

    public static function forget(string $key): void
    {
        Cache::driver('array')->forget('mail-template-'.$key);
    }

    /**
     * Baut die fertige Mail aus Vorlage und Werten.
     *
     * @param  array<string, string|int|float|null>  $values
     * @param  array{subject: string, body: string, button: string|null}|null  $override  ungespeicherter Entwurf (Vorschau)
     */
    public static function message(string $key, array $values, ?string $actionUrl = null, ?array $override = null): MailMessage
    {
        $tpl = $override ?? self::current($key);
        $values = self::withCommon($values);

        $mail = (new MailMessage)->subject(self::fill($tpl['subject'], $values, false));

        $buttonPlaced = false;
        foreach (self::lines($tpl['body'], $values) as $line) {
            if ($line === '{button}') {
                if ($actionUrl && filled($tpl['button'])) {
                    $mail->action(self::fill($tpl['button'], $values, false), $actionUrl);
                    $buttonPlaced = true;
                }

                continue;
            }
            $mail->line($line);
        }

        // Kein {button} im Text, aber ein Link nötig: Button ans Ende.
        if (! $buttonPlaced && $actionUrl && filled($tpl['button'])) {
            $mail->action(self::fill($tpl['button'], $values, false), $actionUrl);
        }

        return $mail;
    }

    /**
     * Platzhalter in $text, die die Vorlage $key nicht kennt.
     *
     * @return list<string>
     */
    public static function unknownPlaceholders(string $key, string $text): array
    {
        $allowed = array_merge(array_keys(self::definition($key)['placeholders']), array_keys(self::COMMON), ['button']);
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_values(array_diff(array_unique($m[1]), $allowed));
    }

    /**
     * @param  array<string, string|int|float|null>  $values
     * @return list<string>
     */
    private static function lines(string $body, array $values): array
    {
        $result = [];
        foreach (preg_split('/\R/', $body) as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            if ($raw === '{button}') {
                $result[] = $raw;

                continue;
            }

            // Zeile entfällt, wenn alle enthaltenen Platzhalter leer sind.
            preg_match_all('/\{([a-z_]+)\}/', $raw, $m);
            if ($m[1] !== [] && collect($m[1])->every(fn ($p) => array_key_exists($p, $values) && blank($values[$p]))) {
                continue;
            }

            $result[] = self::fill($raw, $values, true);
        }

        return $result;
    }

    /**
     * @param  array<string, string|int|float|null>  $values
     */
    private static function fill(string $text, array $values, bool $markdown): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($values, $markdown) {
            if (! array_key_exists($m[1], $values)) {
                return $m[0];
            }
            $value = (string) ($values[$m[1]] ?? '');

            // Eingaben von Gästen dürfen die Formatierung nicht verändern.
            return $markdown ? addcslashes($value, '\\*_[]`#<>') : $value;
        }, $text);
    }

    /**
     * @param  array<string, string|int|float|null>  $values
     * @return array<string, string|int|float|null>
     */
    private static function withCommon(array $values): array
    {
        return $values + [
            'vereinsheim' => Setting::get('house_name'),
            'kontakt_email' => Setting::get('contact_email'),
            'app' => config('app.name'),
        ];
    }
}
