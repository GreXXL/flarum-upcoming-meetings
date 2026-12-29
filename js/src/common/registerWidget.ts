import Widgets from 'ext:fof/forum-widgets-core/common/extend/Widgets';
import type AdminApplication from 'flarum/admin/AdminApplication';
import type ForumApplication from 'flarum/forum/ForumApplication';
import MeetingsWidget from './components/MeetingsWidget';

export default function registerWidget(app: ForumApplication | AdminApplication) {
  new Widgets()
    .add({
      key: 'upcomingMeetings',
      component: MeetingsWidget,
      isDisabled: (): boolean => !app.forum.attribute<boolean>('canViewUpcomingMeetings'),
      isUnique: true,
      placement: 'end',
      position: 2,
    })
    .extend(app, 'grexxl-upcoming-meetings');
}
