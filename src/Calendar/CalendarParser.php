<?php

namespace GreXXL\UpcomingMeetings\Calendar;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Settings;
use Sabre\VObject\TimeZoneUtil;
use Throwable;
use UnexpectedValueException;

/**
 * Turns an iCalendar document into the meetings that are running or start soon.
 */
class CalendarParser
{
    /** A daily series passes sabre's default of 3500 after less than ten years. */
    private const MAX_INSTANCES = 40000;

    public const MAX_MEETINGS = 100;

    public function __construct(private readonly JoinLinkFinder $links)
    {
    }

    /**
     * @return list<array<string, mixed>> sorted by start time
     */
    public function parse(string $ics, DateTimeImmutable $now, int $daysAhead): array
    {
        try {
            $calendar = Reader::read($ics, Reader::OPTION_FORGIVING | Reader::OPTION_IGNORE_INVALID_LINES);
        } catch (Throwable $e) {
            throw new FeedException(FeedException::NOT_A_CALENDAR);
        }

        if (! $calendar instanceof VCalendar) {
            throw new FeedException(FeedException::NOT_A_CALENDAR);
        }

        $zone = $this->zone($calendar);
        $until = $now->modify("+$daysAhead days");
        $groups = [];

        foreach ($calendar->select('VEVENT') as $index => $event) {
            $uid = (string) ($event->UID ?? '');
            $groups[$uid === '' ? "#$index" : $uid][] = $event;
        }

        $meetings = [];
        $previousMax = Settings::$maxRecurrences;
        Settings::$maxRecurrences = self::MAX_INSTANCES;

        try {
            foreach ($groups as $events) {
                try {
                    foreach ($this->instances($events, $now, $until, $zone) as $meeting) {
                        $meetings[] = $meeting;
                    }
                } catch (Throwable) {
                    // One broken event must not hide the rest of the calendar.
                }
            }
        } finally {
            Settings::$maxRecurrences = $previousMax;
        }

        usort($meetings, fn (array $a, array $b) => [$a['sort'], $a['title']] <=> [$b['sort'], $b['title']]);

        return array_map(
            fn (array $meeting) => array_diff_key($meeting, ['sort' => null]),
            array_slice($meetings, 0, self::MAX_MEETINGS)
        );
    }

    private function zone(VCalendar $calendar): DateTimeZone
    {
        $name = (string) ($calendar->{'X-WR-TIMEZONE'} ?? '');

        try {
            return $name === '' ? new DateTimeZone('UTC') : TimeZoneUtil::getTimeZone($name, $calendar);
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    /**
     * @param VEvent[] $events all components sharing one UID
     * @return iterable<array<string, mixed>>
     */
    private function instances(array $events, DateTimeImmutable $now, DateTimeImmutable $until, DateTimeZone $zone): iterable
    {
        $recurring = false;

        foreach ($events as $event) {
            $recurring = $recurring || isset($event->RRULE) || isset($event->RDATE);
        }

        if (! $recurring) {
            foreach ($events as $event) {
                $start = $this->startProperty($event)->getDateTime($zone);
                $meeting = $this->meeting($event, $start, $this->end($event, $start, $zone), $now, $until);

                if ($meeting) {
                    yield $meeting;
                }
            }

            return;
        }

        $iterator = new EventIterator($events, null, $zone);
        // Start a day early so that a running instance is not skipped.
        $iterator->fastForward($now->modify('-1 day'));

        while ($iterator->valid() && $iterator->getDtStart() < $until) {
            $meeting = $this->meeting($iterator->getEventObject(), $iterator->getDtStart(), $iterator->getDtEnd(), $now, $until);

            if ($meeting) {
                yield $meeting;
            }

            $iterator->next();
        }
    }

    private function startProperty(VEvent $event): DateTimeProperty
    {
        $property = $event->select('DTSTART')[0] ?? null;

        // Thrown per event, so only the broken one is skipped.
        return $property instanceof DateTimeProperty ? $property : throw new UnexpectedValueException('Event without a start');
    }

    private function end(VEvent $event, DateTimeInterface $start, DateTimeZone $zone): DateTimeInterface
    {
        $start = DateTimeImmutable::createFromInterface($start);

        if (isset($event->DTEND)) {
            return $event->DTEND->getDateTime($zone);
        }

        if (isset($event->DURATION)) {
            return $start->add($event->DURATION->getDateInterval());
        }

        return $this->startProperty($event)->hasTime() ? $start : $start->modify('+1 day');
    }

    /**
     * @return array<string, mixed>|null null if the event must not or need not be listed
     */
    private function meeting(VEvent $event, DateTimeInterface $start, DateTimeInterface $end, DateTimeImmutable $now, DateTimeImmutable $until): ?array
    {
        if (
            strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED'
            || in_array(strtoupper((string) ($event->CLASS ?? '')), ['PRIVATE', 'CONFIDENTIAL'], true)
            || $end <= $now
            || $start >= $until
        ) {
            return null;
        }

        $allDay = ! $this->startProperty($event)->hasTime();
        $join = $this->links->find($event);
        $location = trim((string) ($event->LOCATION ?? ''));

        return [
            'sort' => $start->getTimestamp(),
            'title' => mb_substr(trim((string) ($event->SUMMARY ?? '')), 0, 200),
            // All-day events are calendar dates, not instants: no time zone conversion.
            'start' => $allDay ? $start->format('Y-m-d') : $this->utc($start),
            'end' => $allDay ? $end->format('Y-m-d') : $this->utc($end),
            'allDay' => $allDay,
            // Links in the location are offered as buttons instead.
            'location' => $location === '' || preg_match('#https?://#i', $location) ? null : mb_substr($location, 0, 200),
            'joinUrl' => $join['url'] ?? null,
            'provider' => $join['provider'] ?? null,
            'url' => JoinLinkFinder::webUrl((string) ($event->URL ?? '')),
        ];
    }

    private function utc(DateTimeInterface $time): string
    {
        return DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
