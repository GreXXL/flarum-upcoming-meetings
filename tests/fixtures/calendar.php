<?php

/**
 * An iCalendar document with events placed relative to the given moment.
 */
function meetingsFixture(DateTimeImmutable $now): string
{
    $utc = fn (string $offset) => $now->modify($offset)->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $date = fn (string $offset) => $now->modify($offset)->format('Ymd');
    $event = fn (array $lines) => "BEGIN:VEVENT\r\n".implode("\r\n", $lines)."\r\nEND:VEVENT\r\n";

    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nX-WR-TIMEZONE:Europe/Berlin\r\n"
        .$event(['UID:running', 'SUMMARY:Community call', 'DTSTART:'.$utc('-10 minutes'), 'DTEND:'.$utc('+50 minutes'),
            'X-GOOGLE-CONFERENCE:https://meet.google.com/abc-defg-hij'])
        .$event(['UID:teams', 'SUMMARY:Planning', 'DTSTART:'.$utc('+2 days'), 'DURATION:PT1H',
            'DESCRIPTION:Join: <https://teams.microsoft.com/l/meetup-join/19%3ameeting_x%40thread.v2/0>\\nSecret agenda'])
        .$event(['UID:office', 'SUMMARY:Office day <script>alert(1)</script> 🎉', 'DTSTART;VALUE=DATE:'.$date('+3 days'), 'DTEND;VALUE=DATE:'.$date('+4 days'),
            'LOCATION:Room 4', 'URL:https://example.org/office'])
        .$event(['UID:private', 'SUMMARY:Private', 'CLASS:PRIVATE', 'DTSTART:'.$utc('+1 day'), 'DTEND:'.$utc('+25 hours')])
        .$event(['UID:cancelled', 'SUMMARY:Cancelled', 'STATUS:CANCELLED', 'DTSTART:'.$utc('+1 day'), 'DTEND:'.$utc('+25 hours')])
        .$event(['UID:past', 'SUMMARY:Past', 'DTSTART:'.$utc('-2 days'), 'DTEND:'.$utc('-47 hours')])
        .$event(['UID:far', 'SUMMARY:Far away', 'DTSTART:'.$utc('+200 days'), 'DTEND:'.$utc('+201 days')])
        ."END:VCALENDAR\r\n";
}
