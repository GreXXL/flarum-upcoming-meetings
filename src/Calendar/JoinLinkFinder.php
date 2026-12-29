<?php

namespace GreXXL\UpcomingMeetings\Calendar;

use Sabre\VObject\Component\VEvent;

/**
 * Finds the "join the call" link of an event. Only links of known meeting services
 * are called join links; any other link is left to the caller.
 */
class JoinLinkFinder
{
    /** provider name => pattern matched against "host/path" */
    private const PROVIDERS = [
        'Microsoft Teams' => '#^(teams\.microsoft\.com/(l/meetup-join|meet)/|teams\.live\.com/meet/)#i',
        'Google Meet' => '#^meet\.google\.com/[a-z]#i',
        'Zoom' => '#^([\w-]+\.)?zoom(gov)?\.(us|com)/(j|my|w|wc|s)/#i',
        'Webex' => '#^[\w-]+\.webex\.com/.+#i',
        'Jitsi' => '#^(meet\.jit\.si|8x8\.vc)/.+#i',
        'Whereby' => '#^([\w-]+\.)?whereby\.com/.+#i',
        'GoTo Meeting' => '#^((www|global)\.)?(gotomeeting\.com/join/|meet\.goto\.com/)#i',
        'Skype' => '#^(join\.skype\.com/|meet\.lync\.com/)#i',
        'Discord' => '#^(discord\.gg/|(www\.)?discord\.com/(invite|events)/)#i',
        'FaceTime' => '#^facetime\.apple\.com/join#i',
        'BigBlueButton' => '#^[^/]+/(b|rooms|bigbluebutton)/.+/join$|^[^/]*bbb[^/]*/.+#i',
    ];

    /** Properties that exist only to carry a conference link. */
    private const CONFERENCE_PROPERTIES = ['X-MICROSOFT-SKYPETEAMSMEETINGURL', 'X-GOOGLE-CONFERENCE', 'CONFERENCE'];

    /**
     * @return array{url: string, provider: string|null}|null
     */
    public function find(VEvent $event): ?array
    {
        foreach (self::CONFERENCE_PROPERTIES as $name) {
            foreach ($event->select($name) as $property) {
                if ($url = self::webUrl((string) $property)) {
                    return ['url' => $url, 'provider' => $this->provider($url)];
                }
            }
        }

        foreach (['LOCATION', 'URL', 'DESCRIPTION', 'X-ALT-DESC'] as $name) {
            foreach ($this->links((string) ($event->{$name} ?? '')) as $url) {
                if ($provider = $this->provider($url)) {
                    return ['url' => $url, 'provider' => $provider];
                }
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    private function links(string $text): array
    {
        preg_match_all('#https?://[^\s<>"\'\\\\|]+#i', $text, $matches);

        return array_values(array_filter(array_map(
            fn (string $url) => self::webUrl(rtrim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5), '.,;:!?)]}')),
            $matches[0]
        )));
    }

    private function provider(string $url): ?string
    {
        $parts = parse_url($url);
        $target = ($parts['host'] ?? '').($parts['path'] ?? '');

        foreach (self::PROVIDERS as $provider => $pattern) {
            if (preg_match($pattern, $target)) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Returns the URL if it is a plain web link, unwrapping Outlook's Safe Links.
     */
    public static function webUrl(string $url): ?string
    {
        $url = trim($url);

        if (! preg_match('#^https?://[^\s"<>\\\\]+$#i', $url) || strlen($url) > 2000) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (str_ends_with($host, '.safelinks.protection.outlook.com')) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $inner = $query['url'] ?? null;

            return is_string($inner) ? self::webUrl($inner) : null;
        }

        return $host === '' ? null : $url;
    }
}
