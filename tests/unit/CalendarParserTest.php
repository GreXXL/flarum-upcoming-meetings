<?php

namespace GreXXL\UpcomingMeetings\Tests\unit;

use DateTimeImmutable;
use GreXXL\UpcomingMeetings\Calendar\CalendarParser;
use GreXXL\UpcomingMeetings\Calendar\FeedException;
use GreXXL\UpcomingMeetings\Calendar\JoinLinkFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../fixtures/calendar.php';

class CalendarParserTest extends TestCase
{
    private function parse(string $ics, string $now = '2026-06-01T12:00:00Z', int $days = 30): array
    {
        return (new CalendarParser(new JoinLinkFinder()))->parse($ics, new DateTimeImmutable($now), $days);
    }

    private function calendar(string ...$events): string
    {
        $body = '';
        foreach ($events as $event) {
            $body .= "BEGIN:VEVENT\n$event\nEND:VEVENT\n";
        }

        return "BEGIN:VCALENDAR\nVERSION:2.0\n{$body}END:VCALENDAR\n";
    }

    #[Test]
    public function lists_running_and_future_events_in_order(): void
    {
        $meetings = $this->parse(meetingsFixture(new DateTimeImmutable('2026-06-01T12:00:00Z')));

        $this->assertSame(['Community call', 'Planning', 'Office day <script>alert(1)</script> 🎉'], array_column($meetings, 'title'));
        $this->assertSame('Google Meet', $meetings[0]['provider']);
        $this->assertSame('Microsoft Teams', $meetings[1]['provider']);
        $this->assertSame('2026-06-03T13:00:00Z', $meetings[1]['end']);
        $this->assertTrue($meetings[2]['allDay']);
        $this->assertSame('2026-06-04', $meetings[2]['start']);
        $this->assertSame('Room 4', $meetings[2]['location']);
        $this->assertNull($meetings[2]['joinUrl']);
        $this->assertSame('https://example.org/office', $meetings[2]['url']);
        $this->assertStringNotContainsString('Secret agenda', json_encode($meetings));
    }

    #[Test]
    public function expands_recurrences_across_daylight_saving_with_exceptions(): void
    {
        // Weekly at 10:00 Berlin; Germany changes to summer time on 29 March 2026.
        $ics = $this->calendar(
            "UID:w\nSUMMARY:Weekly\nDTSTART;TZID=Europe/Berlin:20260316T100000\nDTEND;TZID=Europe/Berlin:20260316T110000\nRRULE:FREQ=WEEKLY;COUNT=5\nEXDATE;TZID=Europe/Berlin:20260323T100000",
            "UID:w\nSUMMARY:Moved\nRECURRENCE-ID;TZID=Europe/Berlin:20260406T100000\nDTSTART;TZID=Europe/Berlin:20260407T150000\nDTEND;TZID=Europe/Berlin:20260407T160000",
        );

        $meetings = $this->parse($ics, '2026-03-01T00:00:00Z', 90);

        $this->assertSame(
            ['2026-03-16T09:00:00Z', '2026-03-30T08:00:00Z', '2026-04-07T13:00:00Z', '2026-04-13T08:00:00Z'],
            array_column($meetings, 'start')
        );
        $this->assertSame('Moved', $meetings[2]['title']);
    }

    #[Test]
    public function reads_windows_time_zone_names_from_outlook(): void
    {
        $meetings = $this->parse($this->calendar("UID:o\nSUMMARY:O\nDTSTART;TZID=W. Europe Standard Time:20260610T100000\nDTEND;TZID=W. Europe Standard Time:20260610T110000"));

        $this->assertSame('2026-06-10T08:00:00Z', $meetings[0]['start']);
    }

    #[Test]
    public function an_old_daily_series_is_still_listed(): void
    {
        $meetings = $this->parse($this->calendar("UID:d\nSUMMARY:Daily\nDTSTART:20100101T090000Z\nDTEND:20100101T091500Z\nRRULE:FREQ=DAILY"), days: 2);

        $this->assertSame(['2026-06-02T09:00:00Z', '2026-06-03T09:00:00Z'], array_column($meetings, 'start'));
    }

    #[Test]
    public function a_broken_event_does_not_hide_the_others(): void
    {
        $meetings = $this->parse($this->calendar(
            "UID:bad\nSUMMARY:Bad\nDTSTART:garbage",
            "UID:ok\nSUMMARY:Ok\nDTSTART:20260602T090000Z\nDTEND:20260602T100000Z"
        ));

        $this->assertSame(['Ok'], array_column($meetings, 'title'));
    }

    #[Test]
    public function rejects_a_web_page(): void
    {
        $this->expectException(FeedException::class);
        $this->parse('<!DOCTYPE html><html></html>');
    }

    public static function links(): array
    {
        return [
            'zoom' => ['LOCATION:https://us02web.zoom.us/j/123?pwd=a', 'https://us02web.zoom.us/j/123?pwd=a', 'Zoom'],
            'webex in text' => ['DESCRIPTION:Join at https://acme.webex.com/meet/bob.', 'https://acme.webex.com/meet/bob', 'Webex'],
            'jitsi' => ['URL:https://meet.jit.si/room', 'https://meet.jit.si/room', 'Jitsi'],
            'safelink' => ['DESCRIPTION:https://eur01.safelinks.protection.outlook.com/?url=https%3A%2F%2Fteams.microsoft.com%2Fl%2Fmeetup-join%2Fabc&data=x', 'https://teams.microsoft.com/l/meetup-join/abc', 'Microsoft Teams'],
            'lookalike host' => ['LOCATION:https://zoom.us.evil.example/j/1', null, null],
            'other link' => ['LOCATION:https://example.org/', null, null],
            'script link' => ['X-GOOGLE-CONFERENCE:javascript:alert(1)', null, null],
        ];
    }

    #[Test]
    #[DataProvider('links')]
    public function finds_join_links(string $line, ?string $url, ?string $provider): void
    {
        $meeting = $this->parse($this->calendar("UID:l\nSUMMARY:L\nDTSTART:20260602T090000Z\n$line"))[0];

        $this->assertSame([$url, $provider], [$meeting['joinUrl'], $meeting['provider']]);
    }
}
