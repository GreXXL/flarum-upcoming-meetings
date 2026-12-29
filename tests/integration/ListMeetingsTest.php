<?php

namespace GreXXL\UpcomingMeetings\Tests\integration;

use DateTimeImmutable;
use Flarum\Extend;
use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use GreXXL\UpcomingMeetings\Calendar\FeedClient;
use GreXXL\UpcomingMeetings\Calendar\FeedException;
use PHPUnit\Framework\Attributes\Test;

require_once __DIR__.'/../fixtures/calendar.php';

class ListMeetingsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const SECRET = 'https://calendar.example/private-SECRET-token/basic.ics';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-forum-widgets-core', 'grexxl-upcoming-meetings');
        $this->setting('grexxl-upcoming-meetings.feed_url', self::SECRET);
        $this->prepareDatabase([User::class => [$this->normalUser()]]);
        $this->extend((new Extend\ServiceProvider())->register(FakeFeedProvider::class));
        FakeFeed::$fails = false;
    }

    private function get(?int $userId, array $query = []): array
    {
        $response = $this->send($this->request('GET', '/api/upcoming-meetings', $userId ? ['authenticatedAs' => $userId] : [])->withQueryParams($query));
        $body = (string) $response->getBody();

        $this->assertStringNotContainsString('SECRET', $body);

        return [$response->getStatusCode(), json_decode($body, true)];
    }

    #[Test]
    public function guests_are_refused_by_default(): void
    {
        [$status] = $this->get(null);

        $this->assertContains($status, [401, 403]);
    }

    #[Test]
    public function guests_may_read_when_granted(): void
    {
        $this->prepareDatabase(['group_permission' => [['permission' => 'grexxl-upcoming-meetings.view', 'group_id' => Group::GUEST_ID]]]);

        $this->assertSame(200, $this->get(null)[0]);
    }

    #[Test]
    public function access_can_be_limited_to_chosen_groups(): void
    {
        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'teammate', 'email' => 'teammate@machine.local', 'is_email_confirmed' => 1],
            ],
            Group::class => [['id' => 100, 'name_singular' => 'Team', 'name_plural' => 'Team']],
            'group_user' => [['user_id' => 3, 'group_id' => 100]],
            'group_permission' => [['permission' => 'grexxl-upcoming-meetings.view', 'group_id' => 100]],
        ]);
        // Take away the default grant to all members.
        $this->database()->table('group_permission')
            ->where('permission', 'grexxl-upcoming-meetings.view')
            ->where('group_id', Group::MEMBER_ID)
            ->delete();

        $this->assertSame(403, $this->get(2)[0], 'member outside the group');
        $this->assertSame(200, $this->get(3)[0], 'member of the group');
        $this->assertSame(200, $this->get(1)[0], 'admin');
        $this->assertContains($this->get(null)[0], [401, 403], 'guest');

        foreach ([2 => false, 3 => true] as $userId => $expected) {
            $body = json_decode((string) $this->send($this->request('GET', '/api', ['authenticatedAs' => $userId]))->getBody(), true);
            $this->assertSame($expected, $body['data']['attributes']['canViewUpcomingMeetings']);
        }
    }

    #[Test]
    public function members_get_meetings_limited_by_the_setting(): void
    {
        $this->setting('grexxl-upcoming-meetings.limit', 2);

        [$status, $body] = $this->get(2);

        $this->assertSame(200, $status);
        $this->assertSame(['Community call', 'Planning'], array_column($body['meetings'], 'title'));
        $this->assertArrayNotHasKey('problem', $body);
    }

    #[Test]
    public function failures_are_explained_to_admins_only(): void
    {
        FakeFeed::$fails = true;

        [, $member] = $this->get(2);
        [, $admin] = $this->get(1, ['refresh' => '1']);

        $this->assertSame(['meetings' => [], 'unavailable' => true], $member);
        $this->assertSame('unreachable', $admin['problem']);
    }

    #[Test]
    public function the_feed_address_never_reaches_the_forum_payload(): void
    {
        foreach ([null, 1, 2] as $actor) {
            $response = $this->send($this->request('GET', '/api', $actor ? ['authenticatedAs' => $actor] : []));
            $body = (string) $response->getBody();
            $attributes = json_decode($body, true)['data']['attributes'];

            $this->assertStringNotContainsString('SECRET', $body);
            $this->assertSame($actor !== null, $attributes['canViewUpcomingMeetings']);
        }
    }
}

class FakeFeed extends FeedClient
{
    public static bool $fails = false;

    public function fetch(string $url): string
    {
        if (self::$fails) {
            throw new FeedException(FeedException::UNREACHABLE, 'test');
        }

        return meetingsFixture(new DateTimeImmutable());
    }
}

class FakeFeedProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->bind(FeedClient::class, FakeFeed::class);
    }
}
