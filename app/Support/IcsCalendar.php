<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Minimaler iCalendar-Erzeuger (RFC 5545) für Kalender-Abos.
 * Zeiten werden in UTC geschrieben – das verstehen alle Kalender-Apps ohne VTIMEZONE.
 */
class IcsCalendar
{
    /** @var list<string> */
    private array $events = [];

    public function __construct(
        private readonly string $name,
        private readonly ?string $description = null,
    ) {}

    /**
     * @param  array{uid: string, start: CarbonInterface, end: CarbonInterface, summary: string, location?: string|null, description?: string|null, tentative?: bool, categories?: list<string>, url?: string|null, updated?: CarbonInterface|null}  $event
     */
    public function add(array $event): self
    {
        $lines = [
            'BEGIN:VEVENT',
            'UID:'.$event['uid'],
            'DTSTAMP:'.self::utc($event['updated'] ?? now()),
            'DTSTART:'.self::utc($event['start']),
            'DTEND:'.self::utc($event['end']),
            'SUMMARY:'.self::text($event['summary']),
        ];
        if (filled($event['location'] ?? null)) {
            $lines[] = 'LOCATION:'.self::text($event['location']);
        }
        if (filled($event['description'] ?? null)) {
            $lines[] = 'DESCRIPTION:'.self::text($event['description']);
        }
        if (! empty($event['categories'])) {
            $lines[] = 'CATEGORIES:'.implode(',', array_map(self::text(...), $event['categories']));
        }
        if (filled($event['url'] ?? null)) {
            $lines[] = 'URL:'.$event['url'];
        }
        $lines[] = 'STATUS:'.(($event['tentative'] ?? false) ? 'TENTATIVE' : 'CONFIRMED');
        $lines[] = 'TRANSP:OPAQUE';
        $lines[] = 'END:VEVENT';

        $this->events[] = implode("\r\n", array_map(self::fold(...), $lines));

        return $this;
    }

    public function render(): string
    {
        $head = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Raumteiler//Kalender//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text($this->name),
            'NAME:'.self::text($this->name),
            'X-WR-TIMEZONE:'.config('app.timezone'),
            // Aktualisierung anregen (Apple, Google & Co. entscheiden letztlich selbst)
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];
        if (filled($this->description)) {
            $head[] = 'X-WR-CALDESC:'.self::text($this->description);
        }

        $body = implode("\r\n", array_map(self::fold(...), $head));
        foreach ($this->events as $event) {
            $body .= "\r\n".$event;
        }

        return $body."\r\nEND:VCALENDAR\r\n";
    }

    private static function utc(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    /** Text-Werte maskieren (RFC 5545, 3.3.11). */
    private static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** Zeilen nach 75 Bytes umbrechen, ohne UTF-8-Zeichen zu zerteilen. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = [];
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out[] = $current;
                $current = '';
                $limit = 74; // Folgezeilen beginnen mit einem Leerzeichen
            }
            $current .= $char;
        }
        $out[] = $current;

        return implode("\r\n ", $out);
    }
}
