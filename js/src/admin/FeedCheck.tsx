import type Mithril from 'mithril';
import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';

export default class FeedCheck extends Component {
  private loading = false;
  private result: Mithril.Children = null;

  view() {
    return (
      <div className="Form-group UpcomingMeetingsFeedCheck">
        <Button className="Button" loading={this.loading} onclick={() => this.check()}>
          {app.translator.trans('grexxl-upcoming-meetings.admin.check.button')}
        </Button>
        <p className="helpText" role="status">
          {this.result || app.translator.trans('grexxl-upcoming-meetings.admin.check.help')}
        </p>
      </div>
    );
  }

  async check() {
    this.loading = true;
    this.result = null;

    try {
      const { meetings, problem } = await app.request<{ meetings: unknown[]; problem: string | null }>({
        method: 'GET',
        url: `${app.forum.attribute('apiUrl')}/upcoming-meetings`,
        params: { refresh: 1 },
      });

      this.result = problem
        ? app.translator.trans(`grexxl-upcoming-meetings.admin.check.${problem}`)
        : app.translator.trans('grexxl-upcoming-meetings.admin.check.success', { count: meetings.length });
    } finally {
      this.loading = false;
      m.redraw();
    }
  }
}
