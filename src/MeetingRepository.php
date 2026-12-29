<?php

namespace GreXXL\UpcomingMeetings;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use GreXXL\UpcomingMeetings\Calendar\CalendarParser;
use GreXXL\UpcomingMeetings\Calendar\FeedClient;
use GreXXL\UpcomingMeetings\Calendar\FeedException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Log\LoggerInterface;

class MeetingRepository
{
    private const RETRY_SECONDS = 120;
    private const KEEP_STALE_SECONDS = 86400;

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly Cache $cache,
        private readonly FeedClient $client,
        private readonly CalendarParser $parser,
        private readonly LoggerInterface $log
    ) {
    }

    /**
     * @return array{meetings: list<array<string, mixed>>, problem: string|null}
     */
    public function upcoming(bool $fresh = false): array
    {
        $url = trim((string) $this->settings->get('grexxl-upcoming-meetings.feed_url'));

        if ($url === '') {
            return ['meetings' => [], 'problem' => FeedException::INVALID_URL];
        }

        $days = $this->number('days_ahead', 1, 365);
        $limit = $this->number('limit', 1, 20);
        $ttl = $this->number('cache_minutes', 5, 1440) * 60;

        $key = 'grexxl-upcoming-meetings.'.hash('sha256', "$url|$days");
        $entry = $this->cache->get($key);
        $now = Carbon::now()->getTimestamp();

        if ($fresh || ! is_array($entry) || $entry['retryAt'] <= $now) {
            // One request refreshes; the others are served what is already cached.
            if ($fresh || $this->cache->add("$key.lock", true, 30)) {
                $entry = $this->refresh($url, $days, $ttl, is_array($entry) ? $entry : null);
                $this->cache->put($key, $entry, self::KEEP_STALE_SECONDS);
                $this->cache->forget("$key.lock");
            }
        }

        $meetings = is_array($entry) ? $entry['meetings'] : [];
        $current = Carbon::now();
        // The cache may be minutes old: drop what has ended since.
        $meetings = array_filter($meetings, fn (array $m) => $m['allDay']
            ? $m['end'] >= $current->copy()->subDay()->format('Y-m-d')
            : Carbon::parse($m['end'])->greaterThan($current));

        return [
            'meetings' => array_slice(array_values($meetings), 0, $limit),
            // Nothing cached yet, and another request is still downloading it.
            'problem' => is_array($entry) ? $entry['problem'] : FeedException::UNREACHABLE,
        ];
    }

    private function refresh(string $url, int $days, int $ttl, ?array $previous): array
    {
        $now = Carbon::now();

        try {
            $meetings = $this->parser->parse($this->client->fetch($url), $now->toDateTimeImmutable(), $days);

            return ['meetings' => $meetings, 'problem' => null, 'retryAt' => $now->getTimestamp() + $ttl];
        } catch (FeedException $e) {
            $this->log->warning('[upcoming-meetings] Could not load the calendar feed ('.$e->getMessage().')');

            return [
                'meetings' => $previous['meetings'] ?? [],
                'problem' => $e->reason,
                'retryAt' => $now->getTimestamp() + self::RETRY_SECONDS,
            ];
        }
    }

    private function number(string $key, int $min, int $max): int
    {
        return max($min, min($max, (int) $this->settings->get("grexxl-upcoming-meetings.$key")));
    }
}
