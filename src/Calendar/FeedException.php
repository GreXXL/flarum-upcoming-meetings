<?php

namespace GreXXL\UpcomingMeetings\Calendar;

use RuntimeException;

/**
 * The reason is a fixed code that is safe to show to an admin. It never contains the feed URL.
 */
class FeedException extends RuntimeException
{
    public const INVALID_URL = 'invalid_url';
    public const BLOCKED_HOST = 'blocked_host';
    public const UNREACHABLE = 'unreachable';
    public const TOO_LARGE = 'too_large';
    public const NOT_A_CALENDAR = 'not_a_calendar';

    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail === '' ? $reason : "$reason: $detail");
    }
}
