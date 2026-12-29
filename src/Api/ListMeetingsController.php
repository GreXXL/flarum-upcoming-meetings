<?php

namespace GreXXL\UpcomingMeetings\Api;

use Flarum\Http\RequestUtil;
use GreXXL\UpcomingMeetings\MeetingRepository;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class ListMeetingsController implements RequestHandlerInterface
{
    public function __construct(private readonly MeetingRepository $meetings)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertCan('grexxl-upcoming-meetings.view');

        // Only admins may force a download, and only they learn why one failed.
        $fresh = $actor->isAdmin() && ($request->getQueryParams()['refresh'] ?? null) === '1';
        $result = $this->meetings->upcoming($fresh);

        return new JsonResponse([
            'meetings' => $result['meetings'],
            'unavailable' => $result['problem'] !== null && $result['meetings'] === [],
        ] + ($actor->isAdmin() ? ['problem' => $result['problem']] : []));
    }
}
