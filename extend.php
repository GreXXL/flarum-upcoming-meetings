<?php

namespace GreXXL\UpcomingMeetings;

use Flarum\Api\Context;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\Settings\SettingsRepositoryInterface;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Routes('api'))
        ->get('/upcoming-meetings', 'grexxl-upcoming-meetings.index', Api\ListMeetingsController::class),

    // The feed URL is deliberately never serialized: private calendar addresses are secrets.
    (new Extend\Settings())
        ->default('grexxl-upcoming-meetings.feed_url', '')
        ->default('grexxl-upcoming-meetings.title', '')
        ->default('grexxl-upcoming-meetings.limit', 5)
        ->default('grexxl-upcoming-meetings.days_ahead', 30)
        ->default('grexxl-upcoming-meetings.cache_minutes', 15)
        ->serializeToForum('grexxlUpcomingMeetingsTitle', 'grexxl-upcoming-meetings.title', 'strval'),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(fn () => [
            Schema\Boolean::make('canViewUpcomingMeetings')
                ->get(fn ($model, Context $context) => $context->getActor()->can('grexxl-upcoming-meetings.view')
                    && trim((string) resolve(SettingsRepositoryInterface::class)->get('grexxl-upcoming-meetings.feed_url')) !== ''),
        ]),
];
