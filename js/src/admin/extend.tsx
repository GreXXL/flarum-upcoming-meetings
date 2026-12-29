import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';
import FeedCheck from './FeedCheck';

const t = (key: string) => app.translator.trans(`grexxl-upcoming-meetings.admin.${key}`);
const setting = (name: string) => `grexxl-upcoming-meetings.${name}`;

export default [
  new Extend.Admin()
    .setting(() => ({ setting: setting('feed_url'), type: 'text', label: t('settings.feed_url_label'), help: t('settings.feed_url_help') }))
    .setting(() => ({ setting: setting('title'), type: 'text', label: t('settings.title_label'), help: t('settings.title_help') }))
    .setting(() => ({ setting: setting('limit'), type: 'number', min: 1, max: 20, label: t('settings.limit_label') }))
    .setting(() => ({ setting: setting('days_ahead'), type: 'number', min: 1, max: 365, label: t('settings.days_ahead_label') }))
    .setting(() => ({ setting: setting('cache_minutes'), type: 'number', min: 5, max: 1440, label: t('settings.cache_minutes_label') }))
    .customSetting(() => <FeedCheck />)
    .permission(() => ({ icon: 'fas fa-calendar-day', label: t('permissions.view_label'), permission: setting('view'), allowGuest: true }), 'view'),
];
