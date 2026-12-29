import type Mithril from 'mithril';
import app from 'flarum/common/app';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import LinkButton from 'flarum/common/components/LinkButton';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import classList from 'flarum/common/utils/classList';
import Widget, { type WidgetAttrs } from 'ext:fof/forum-widgets-core/common/components/Widget';
import { formatWhen, hasEnded, isRunning, type Meeting } from '../meetingTime';

/** How old the list may get before it is loaded again. */
const STALE_AFTER = 5 * 60 * 1000;
/** How often the "happening now" marker is brought up to date. */
const TICK = 30 * 1000;

type State = {
  meetings?: Meeting[];
  unavailable?: boolean;
  failed?: boolean;
  loading?: boolean;
  loadedAt?: number;
};

export default class MeetingsWidget extends Widget<WidgetAttrs> {
  private timer?: ReturnType<typeof setInterval>;

  oncreate(vnode: Mithril.VnodeDOM<WidgetAttrs, this>) {
    super.oncreate(vnode);
    this.refreshIfStale();

    this.timer = setInterval(() => {
      if (document.visibilityState !== 'visible') return;

      this.refreshIfStale();
      m.redraw();
    }, TICK);
  }

  onremove(vnode: Mithril.VnodeDOM<WidgetAttrs, this>) {
    super.onremove(vnode);
    clearInterval(this.timer);
  }

  className() {
    return 'UpcomingMeetingsWidget';
  }

  icon() {
    return 'fas fa-calendar-day';
  }

  title() {
    return app.forum.attribute<string>('grexxlUpcomingMeetingsTitle') || app.translator.trans('grexxl-upcoming-meetings.lib.widget.title');
  }

  content(): Mithril.Children {
    const state = this.attrs.state as State;
    const meetings = state.meetings?.filter((meeting) => !hasEnded(meeting));

    if (!meetings) {
      return state.failed ? this.failure() : <LoadingIndicator display="block" />;
    }

    if (!meetings.length) {
      return (
        <p className="UpcomingMeetingsWidget-empty">
          {app.translator.trans(`grexxl-upcoming-meetings.lib.widget.${state.unavailable ? 'unavailable' : 'empty'}`)}
        </p>
      );
    }

    return <ul className="UpcomingMeetingsWidget-list">{meetings.map((meeting) => this.item(meeting))}</ul>;
  }

  item(meeting: Meeting): Mithril.Children {
    const running = isRunning(meeting);
    const title = meeting.title || app.translator.trans('grexxl-upcoming-meetings.lib.widget.untitled');

    return (
      <li className={classList('UpcomingMeetingsWidget-item', { 'UpcomingMeetingsWidget-item--running': running })}>
        <div className="UpcomingMeetingsWidget-when">
          {running && <span className="UpcomingMeetingsWidget-now">{app.translator.trans('grexxl-upcoming-meetings.lib.widget.now')}</span>}
          <time datetime={meeting.start}>{formatWhen(meeting)}</time>
        </div>

        <div className="UpcomingMeetingsWidget-title">{title}</div>

        {meeting.location && (
          <div className="UpcomingMeetingsWidget-location">
            <Icon name="fas fa-location-dot" /> {meeting.location}
          </div>
        )}

        {meeting.joinUrl ? (
          <LinkButton
            className={classList('Button Button--block UpcomingMeetingsWidget-join', { 'Button--primary': running })}
            icon="fas fa-video"
            href={meeting.joinUrl}
            external={true}
            target="_blank"
            rel="noopener noreferrer nofollow"
          >
            {meeting.provider
              ? app.translator.trans('grexxl-upcoming-meetings.lib.widget.join_with', { provider: meeting.provider })
              : app.translator.trans('grexxl-upcoming-meetings.lib.widget.join')}
          </LinkButton>
        ) : (
          meeting.url && (
            <a className="UpcomingMeetingsWidget-details" href={meeting.url} target="_blank" rel="noopener noreferrer nofollow">
              {app.translator.trans('grexxl-upcoming-meetings.lib.widget.details')}
            </a>
          )
        )}
      </li>
    );
  }

  failure(): Mithril.Children {
    return (
      <div className="UpcomingMeetingsWidget-empty">
        <p>{app.translator.trans('grexxl-upcoming-meetings.lib.widget.unavailable')}</p>
        <Button className="Button" onclick={() => this.load()}>
          {app.translator.trans('grexxl-upcoming-meetings.lib.widget.retry')}
        </Button>
      </div>
    );
  }

  refreshIfStale() {
    const { loadedAt } = this.attrs.state as State;

    if (!loadedAt || Date.now() - loadedAt > STALE_AFTER) this.load();
  }

  async load() {
    // The state outlives this component, so the list is not reloaded on every navigation.
    const state = this.attrs.state as State;

    if (state.loading) return;

    state.loading = true;
    state.failed = false;

    try {
      const response = await app.request<{ meetings: Meeting[]; unavailable: boolean }>({
        method: 'GET',
        url: `${app.forum.attribute('apiUrl')}/upcoming-meetings`,
        errorHandler: () => {},
      });

      state.meetings = response.meetings;
      state.unavailable = response.unavailable;
    } catch {
      state.failed = true;
    } finally {
      state.loading = false;
      // Try again soon after a failure, instead of waiting until the list is stale.
      state.loadedAt = state.failed || state.unavailable ? Date.now() - STALE_AFTER + TICK : Date.now();
      m.redraw();
    }
  }
}
