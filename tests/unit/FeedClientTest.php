<?php

namespace GreXXL\UpcomingMeetings\Tests\unit;

use GreXXL\UpcomingMeetings\Calendar\FeedClient;
use GreXXL\UpcomingMeetings\Calendar\FeedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FeedClientTest extends TestCase
{
    public static function refused(): array
    {
        return array_map(fn (string $url) => [$url], [
            'http://8.8.8.8/a.ics', 'file:///etc/passwd', 'https://user:pw@8.8.8.8/', 'https://8.8.8.8:8443/',
            'https://127.0.0.1/', 'https://10.0.0.5/', 'https://192.168.1.1/', 'https://172.16.0.1/', 'https://169.254.169.254/',
            'https://100.64.0.1/', 'https://0.0.0.0/', 'https://224.0.0.1/', 'https://[::1]/', 'https://[fd00::1]/',
            'https://[fe80::1]/', 'https://[::ffff:127.0.0.1]/', 'https://[64:ff9b::a00:1]/', 'https://[ff02::1]/',
        ]);
    }

    #[Test]
    #[DataProvider('refused')]
    public function refuses_unsafe_addresses(string $url): void
    {
        $this->expectException(FeedException::class);
        (new FeedClient())->check($url);
    }

    #[Test]
    public function accepts_webcal_links_to_public_addresses(): void
    {
        $this->assertSame(['https://8.8.8.8/a.ics', '8.8.8.8', '8.8.8.8'], (new FeedClient())->check('webcal://8.8.8.8/a.ics'));
    }

    #[Test]
    public function checks_every_redirect(): void
    {
        $client = new class extends FeedClient {
            protected function request(string $url, string $host, string $ip): array
            {
                return [302, '', 'https://127.0.0.1/internal'];
            }
        };

        try {
            $client->fetch('https://8.8.8.8/a.ics');
            $this->fail('The redirect was followed');
        } catch (FeedException $e) {
            $this->assertSame(FeedException::BLOCKED_HOST, $e->reason);
        }
    }

    #[Test]
    public function refuses_a_name_with_any_private_address(): void
    {
        $client = new class extends FeedClient {
            protected function resolve(string $host): array
            {
                return ['8.8.8.8', '10.0.0.1'];
            }
        };

        $this->expectException(FeedException::class);
        $client->check('https://rebind.example/');
    }
}
