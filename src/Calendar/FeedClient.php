<?php

namespace GreXXL\UpcomingMeetings\Calendar;

/**
 * Downloads a calendar feed. The URL is checked on every hop: https only, public
 * addresses only, and the connection is pinned to the address that was checked.
 */
class FeedClient
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_REDIRECTS = 3;

    public function fetch(string $url): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$url, $host, $ip] = $this->check($url);
            [$status, $body, $location] = $this->request($url, $host, $ip);

            if ($status >= 300 && $status < 400 && $location !== '') {
                $url = $location;
                continue;
            }

            if ($status !== 200) {
                throw new FeedException(FeedException::UNREACHABLE, "HTTP $status");
            }

            return $body;
        }

        throw new FeedException(FeedException::UNREACHABLE, 'too many redirects');
    }

    /**
     * @return array{string, string, string} normalized URL, host, address to connect to
     */
    public function check(string $url): array
    {
        // Calendar apps hand out webcal:// links; they are https underneath.
        $url = preg_replace('#^webcals?://#i', 'https://', trim($url));
        $parts = parse_url($url);

        if (
            ! is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || ($parts['port'] ?? 443) !== 443
            || preg_match('/[\s\\\\]/', $url)
        ) {
            throw new FeedException(FeedException::INVALID_URL);
        }

        $host = trim($parts['host'], '[]');
        $addresses = $this->resolve($host);

        if ($addresses === []) {
            throw new FeedException(FeedException::UNREACHABLE, 'host does not resolve');
        }

        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                throw new FeedException(FeedException::BLOCKED_HOST);
            }
        }

        return [$url, $host, $addresses[0]];
    }

    private function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        // Multicast, and IPv6 forms that carry an IPv4 address inside them.
        return ! preg_match('/^(2(2[4-9]|3\d)\.|ff|64:ff9b:|2002:|::)/i', $address);
    }

    /**
     * @return string[]
     */
    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_merge($ipv4, $ipv6);
    }

    /**
     * @return array{int, string, string} status, body, redirect target
     */
    protected function request(string $url, string $host, string $ip): array
    {
        $body = '';
        $tooLarge = false;
        $handle = curl_init($url);

        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => [sprintf('%s:443:%s', $host, str_contains($ip, ':') ? "[$ip]" : $ip)],
            // A proxy would resolve the name itself and bypass the address check.
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Flarum-Upcoming-Meetings',
            CURLOPT_HTTPHEADER => ['Accept: text/calendar, text/plain;q=0.8, */*;q=0.1'],
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;

                    return 0;
                }

                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($handle);
        $error = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $location = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);

        if ($tooLarge) {
            throw new FeedException(FeedException::TOO_LARGE);
        }

        if ($ok === false) {
            // Only the error number: curl's message can contain the secret URL.
            throw new FeedException(FeedException::UNREACHABLE, "curl error $error");
        }

        return [$status, $body, $location];
    }
}
